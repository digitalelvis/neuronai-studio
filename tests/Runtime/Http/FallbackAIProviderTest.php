<?php

namespace DigitalElvis\NeuronAIStudio\Tests\Runtime\Http;

use DigitalElvis\NeuronAIStudio\Models\StudioRun;
use DigitalElvis\NeuronAIStudio\Models\StudioThread;
use DigitalElvis\NeuronAIStudio\Models\StudioTrace;
use DigitalElvis\NeuronAIStudio\Models\StudioTraceSpan;
use DigitalElvis\NeuronAIStudio\Registry\ProviderRegistry;
use DigitalElvis\NeuronAIStudio\Runtime\AgentRunner;
use DigitalElvis\NeuronAIStudio\Runtime\BuilderWorkflowState;
use DigitalElvis\NeuronAIStudio\Runtime\GraphContext;
use DigitalElvis\NeuronAIStudio\Runtime\Http\FallbackAIProvider;
use DigitalElvis\NeuronAIStudio\Runtime\Http\HttpClientFactory;
use DigitalElvis\NeuronAIStudio\Runtime\Http\RetryConfig;
use DigitalElvis\NeuronAIStudio\Runtime\McpToolResolver;
use DigitalElvis\NeuronAIStudio\Runtime\MessageFactory;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\LlmNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\StructuredOutput\StructuredOutputResolver;
use DigitalElvis\NeuronAIStudio\Runtime\TelemetryTracker;
use DigitalElvis\NeuronAIStudio\Runtime\ToolEventExtractor;
use DigitalElvis\NeuronAIStudio\Runtime\ToolResolver;
use DigitalElvis\NeuronAIStudio\Tests\TestCase;
use Generator;
use Illuminate\Support\Str;
use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\Stream\Chunks\TextChunk;
use NeuronAI\Chat\Messages\Usage;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\Observability\Events\InferenceStop;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\Gemini\Gemini;
use NeuronAI\Providers\MessageMapperInterface;
use NeuronAI\Providers\ToolMapperInterface;

class FallbackAIProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        app(HttpClientFactory::class)->clearExtensions();

        parent::tearDown();
    }

    public function test_chat_structured_and_pre_chunk_stream_fall_back_on_retryable_error(): void
    {
        $logger = new ArrayTestLogger;
        $config = RetryConfig::fromConfig(['max_attempts' => 3]);
        $req = HttpRequest::post('gemini-3.5-flash:generateContent');
        $err503 = new HttpException('503 unavailable', $req, new HttpResponse(503, 'unavailable'));

        $primary = new ScriptedAIProvider(
            chatHandler: fn () => throw $err503,
            streamHandler: function () use ($err503): Generator {
                if (false) {
                    yield;
                }
                throw $err503;
            },
            structuredHandler: fn () => throw $err503,
        );

        $fallbackCalls = 0;
        $fallback = new ScriptedAIProvider(
            chatHandler: function () use (&$fallbackCalls): Message {
                $fallbackCalls++;

                return (new AssistantMessage('from-lite-chat'))->setUsage(new Usage(10, 5));
            },
            streamHandler: function () use (&$fallbackCalls): Generator {
                $fallbackCalls++;
                yield new TextChunk('msg_1', 'from-');
                yield new TextChunk('msg_1', 'lite-stream');

                return (new AssistantMessage('from-lite-stream'))->setUsage(new Usage(12, 6));
            },
            structuredHandler: function () use (&$fallbackCalls): Message {
                $fallbackCalls++;

                return new AssistantMessage('{"ok":true}');
            },
        );

        $provider = new FallbackAIProvider(
            primary: $primary,
            primaryProviderName: 'gemini',
            primaryModel: 'gemini-3.5-flash',
            fallbacks: [[
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
                'resolver' => fn () => $fallback,
            ]],
            config: $config,
            logger: $logger,
        );

        $provider->systemPrompt('Be concise');
        $provider->setTools([]);

        // chat()
        $chatMessage = $provider->chat(new UserMessage('hi'));
        $this->assertSame('from-lite-chat', $chatMessage->getContent());
        $this->assertSame('Be concise', $fallback->lastSystemPrompt);
        $this->assertSame('gemini-3.5-flash-lite', $chatMessage->getMetadata(FallbackAIProvider::FALLBACK_METADATA_KEY)['model']);
        $this->assertSame('gemini-3.5-flash', $chatMessage->getMetadata(FallbackAIProvider::FALLBACK_METADATA_KEY)['from_model']);

        // stream()
        $streamGen = $provider->stream(new UserMessage('hi'));
        $chunks = [];
        foreach ($streamGen as $chunk) {
            $chunks[] = $chunk->content;
        }
        $streamMessage = $streamGen->getReturn();
        $this->assertSame(['from-', 'lite-stream'], $chunks);
        $this->assertSame('from-lite-stream', $streamMessage->getContent());
        $this->assertSame('gemini-3.5-flash-lite', $streamMessage->getMetadata(FallbackAIProvider::FALLBACK_METADATA_KEY)['model']);

        // structured()
        $structuredMessage = $provider->structured(new UserMessage('hi'), \stdClass::class, []);
        $this->assertSame('{"ok":true}', $structuredMessage->getContent());
        $this->assertSame('gemini-3.5-flash-lite', $structuredMessage->getMetadata(FallbackAIProvider::FALLBACK_METADATA_KEY)['model']);

        $this->assertSame(3, $fallbackCalls);
        $this->assertCount(3, $logger->records);
        $this->assertSame('gemini-3.5-flash', $logger->records[0]['context']['from_model']);
        $this->assertSame('gemini-3.5-flash-lite', $logger->records[0]['context']['to_model']);
    }

    public function test_400_client_error_does_not_trigger_fallback(): void
    {
        $config = RetryConfig::fromConfig();
        $req = HttpRequest::post('chat');
        $err400 = new HttpException('400 invalid', $req, new HttpResponse(400, 'bad'));

        $fallbackInvoked = false;
        $provider = new FallbackAIProvider(
            primary: new ScriptedAIProvider(chatHandler: fn () => throw $err400),
            primaryProviderName: 'gemini',
            primaryModel: 'gemini-3.5-flash',
            fallbacks: [[
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
                'resolver' => function () use (&$fallbackInvoked): AIProviderInterface {
                    $fallbackInvoked = true;

                    return new ScriptedAIProvider;
                },
            ]],
            config: $config,
        );

        try {
            $provider->chat(new UserMessage('hi'));
            $this->fail('Expected 400 HttpException');
        } catch (HttpException $exception) {
            $this->assertSame(400, $exception->response?->statusCode);
        }

        $this->assertFalse($fallbackInvoked);
    }

    public function test_stream_failure_after_first_chunk_does_not_trigger_fallback(): void
    {
        $config = RetryConfig::fromConfig();
        $req = HttpRequest::post('stream');
        $err503 = new HttpException('mid-stream 503', $req, new HttpResponse(503, 'down'));

        $fallbackInvoked = false;
        $provider = new FallbackAIProvider(
            primary: new ScriptedAIProvider(
                streamHandler: function () use ($err503): Generator {
                    yield new TextChunk('msg_1', 'hello ');
                    throw $err503;
                },
            ),
            primaryProviderName: 'gemini',
            primaryModel: 'gemini-3.5-flash',
            fallbacks: [[
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash-lite',
                'resolver' => function () use (&$fallbackInvoked): AIProviderInterface {
                    $fallbackInvoked = true;

                    return new ScriptedAIProvider;
                },
            ]],
            config: $config,
        );

        $chunks = [];
        try {
            foreach ($provider->stream(new UserMessage('hi')) as $chunk) {
                $chunks[] = $chunk->content;
            }
            $this->fail('Expected HttpException after first chunk');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->response?->statusCode);
        }

        $this->assertSame(['hello '], $chunks);
        $this->assertFalse($fallbackInvoked);
    }

    public function test_provider_registry_wraps_only_when_fallbacks_configured_and_skips_self_cycles(): void
    {
        config([
            'neuron.provider.gemini.key' => 'test-gemini-key',
            'neuronai-studio.retry.fallbacks' => [],
        ]);

        $registry = app(ProviderRegistry::class);

        $raw = $registry->resolve('gemini', 'gemini-3.5-flash');
        $this->assertInstanceOf(Gemini::class, $raw);

        // Self-cycle only should still return unwrapped Gemini
        config([
            'neuronai-studio.retry.fallbacks' => [
                'gemini' => [
                    'gemini-3.5-flash' => ['gemini-3.5-flash'],
                ],
            ],
        ]);
        $selfCycle = $registry->resolve('gemini', 'gemini-3.5-flash');
        $this->assertInstanceOf(Gemini::class, $selfCycle);

        // Real fallback configured wraps in FallbackAIProvider and uses fallback_max_attempts
        config([
            'neuronai-studio.retry.max_attempts' => 2,
            'neuronai-studio.retry.base_delay_ms' => 0,
            'neuronai-studio.retry.max_delay_ms' => 0,
            'neuronai-studio.retry.fallback_max_attempts' => 1,
            'neuronai-studio.retry.fallbacks' => [
                'gemini' => [
                    'gemini-3.5-flash' => 'gemini-3.1-flash-lite',
                ],
            ],
        ]);

        $callsByUri = [];
        app(HttpClientFactory::class)->createUsing(function () use (&$callsByUri): HttpClientInterface {
            return new class($callsByUri) implements HttpClientInterface
            {
                /** @param array<string, int> $callsByUri */
                public function __construct(public array &$callsByUri) {}

                public function request(HttpRequest $request): HttpResponse
                {
                    $this->callsByUri[$request->uri] = ($this->callsByUri[$request->uri] ?? 0) + 1;
                    if (str_contains($request->uri, 'gemini-3.5-flash:')) {
                        throw new HttpException('503 primary down', $request, new HttpResponse(503, 'down'));
                    }

                    return new HttpResponse(200, json_encode([
                        'candidates' => [['content' => ['parts' => [['text' => 'fallback-ok']]], 'finishReason' => 'STOP']],
                    ], JSON_THROW_ON_ERROR));
                }

                public function stream(HttpRequest $request): \NeuronAI\HttpClient\StreamInterface
                {
                    return new FakeStream([]);
                }

                public function withBaseUri(string $baseUri): HttpClientInterface
                {
                    return $this;
                }

                public function withHeaders(array $headers): HttpClientInterface
                {
                    return $this;
                }

                public function withTimeout(float $timeout): HttpClientInterface
                {
                    return $this;
                }
            };
        });

        $wrapped = $registry->resolve('gemini', 'gemini-3.5-flash');
        $this->assertInstanceOf(FallbackAIProvider::class, $wrapped);
        $this->assertInstanceOf(Gemini::class, $wrapped->getPrimary());

        $result = $wrapped->chat(new UserMessage('hello'));
        $this->assertSame('fallback-ok', $result->getContent());
        $this->assertSame(2, $callsByUri['gemini-3.5-flash:generateContent'] ?? 0);
        $this->assertSame(1, $callsByUri['gemini-3.1-flash-lite:generateContent'] ?? 0);
    }

    public function test_telemetry_tracker_attributes_cost_to_fallback_model_and_records_fallback_span(): void
    {
        config([
            'neuronai-studio.usage.pricing.gemini' => [
                'gemini-3.5-flash' => ['prompt_per_1k' => 0.0015, 'completion_per_1k' => 0.009],
                'gemini-3.1-flash-lite' => ['prompt_per_1k' => 0.00025, 'completion_per_1k' => 0.0015],
            ],
        ]);

        $thread = StudioThread::create(['id' => (string) Str::uuid()]);
        $run = StudioRun::create(['id' => (string) Str::uuid(), 'thread_id' => $thread->id, 'status' => 'running']);
        $trace = StudioTrace::create(['id' => (string) Str::uuid(), 'run_id' => $run->id]);

        $tracker = new TelemetryTracker($run, $trace, true, 'gemini', 'gemini-3.5-flash');

        $response = (new AssistantMessage('from fallback'))
            ->setUsage(new Usage(1000, 1000))
            ->addMetadata(FallbackAIProvider::FALLBACK_METADATA_KEY, [
                'from_provider' => 'gemini',
                'from_model' => 'gemini-3.5-flash',
                'provider' => 'gemini',
                'model' => 'gemini-3.1-flash-lite',
                'status_code' => 503,
                'network_error' => false,
            ]);

        $tracker->onEvent('inference-stop', new \stdClass, new InferenceStop(
            new UserMessage('hi'),
            $response,
        ));

        $llmSpan = StudioTraceSpan::query()->where('trace_id', $trace->id)->where('type', 'llm')->first();
        $this->assertNotNull($llmSpan);
        $this->assertSame('gemini', $llmSpan->provider);
        $this->assertSame('gemini-3.1-flash-lite', $llmSpan->model);
        // (1000/1000)*0.00025 + (1000/1000)*0.0015 = 0.001750
        $this->assertSame('0.001750', $llmSpan->estimated_cost);

        $fallbackSpan = StudioTraceSpan::query()->where('trace_id', $trace->id)->where('type', 'fallback')->first();
        $this->assertNotNull($fallbackSpan);
        $this->assertSame('model_fallback', $fallbackSpan->name);
        $this->assertSame('gemini-3.1-flash-lite', $fallbackSpan->model);
        $this->assertSame(0, (int) $fallbackSpan->estimated_cost);
        $this->assertSame('gemini-3.5-flash', $fallbackSpan->output['from_model']);
    }

    public function test_llm_node_executor_records_fallback_model_on_usage_span(): void
    {
        config([
            'neuronai-studio.usage.pricing.gemini' => [
                'gemini-3.5-flash' => ['prompt_per_1k' => 0.0015, 'completion_per_1k' => 0.009],
                'gemini-3.1-flash-lite' => ['prompt_per_1k' => 0.00025, 'completion_per_1k' => 0.0015],
            ],
        ]);

        $thread = StudioThread::create(['id' => (string) Str::uuid()]);
        $run = StudioRun::create(['id' => (string) Str::uuid(), 'thread_id' => $thread->id, 'status' => 'running']);
        $trace = StudioTrace::create(['id' => (string) Str::uuid(), 'run_id' => $run->id]);

        $fallbackProvider = new FallbackAIProvider(
            primary: new ScriptedAIProvider(
                chatHandler: fn () => throw new HttpException(
                    '503',
                    HttpRequest::post('gemini'),
                    new HttpResponse(503, 'down'),
                ),
            ),
            primaryProviderName: 'gemini',
            primaryModel: 'gemini-3.5-flash',
            fallbacks: [[
                'provider' => 'gemini',
                'model' => 'gemini-3.1-flash-lite',
                'resolver' => fn () => new ScriptedAIProvider(
                    chatHandler: fn () => (new AssistantMessage('node-fallback-reply'))->setUsage(new Usage(1000, 1000)),
                ),
            ]],
            config: RetryConfig::fromConfig(),
        );

        $registry = $this->createMock(ProviderRegistry::class);
        $registry->method('resolve')->willReturn($fallbackProvider);

        $runner = new AgentRunner(
            $registry,
            $this->createMock(ToolResolver::class),
            $this->createMock(McpToolResolver::class),
            new ToolEventExtractor,
            new MessageFactory,
        );

        $executor = new LlmNodeExecutor(
            $registry,
            $runner,
            new MessageFactory,
            app(StructuredOutputResolver::class),
        );

        $context = new GraphContext([], []);
        $state = new BuilderWorkflowState($context, null, [
            '__studio_run_id' => $run->id,
            '__studio_trace_id' => $trace->id,
        ]);

        $executor->execute([
            'data' => [
                'prompt' => 'Say hi',
                'provider' => 'gemini',
                'model' => 'gemini-3.5-flash',
                'output_key' => 'reply',
            ],
        ], $state, $context);

        $this->assertSame('node-fallback-reply', $state->get('reply'));
        $this->assertSame('gemini-3.1-flash-lite', $state->get('__step_usage')['model']);
        $this->assertSame('0.001750', $state->get('__step_usage')['estimated_cost']);

        $span = StudioTraceSpan::query()->where('trace_id', $trace->id)->where('type', 'llm')->first();
        $this->assertNotNull($span);
        $this->assertSame('gemini-3.1-flash-lite', $span->model);
        $this->assertSame('0.001750', $span->estimated_cost);
    }
}

class ScriptedAIProvider implements AIProviderInterface
{
    public ?string $lastSystemPrompt = null;

    /**
     * @param  ?callable(): Message  $chatHandler
     * @param  ?callable(): Generator  $streamHandler
     * @param  ?callable(): Message  $structuredHandler
     */
    public function __construct(
        protected $chatHandler = null,
        protected $streamHandler = null,
        protected $structuredHandler = null,
    ) {}

    public function systemPrompt(?string $prompt): AIProviderInterface
    {
        $this->lastSystemPrompt = $prompt;

        return $this;
    }

    public function setTools(array $tools): AIProviderInterface
    {
        return $this;
    }

    public function messageMapper(): MessageMapperInterface
    {
        throw new \LogicException('Not used in test');
    }

    public function toolPayloadMapper(): ToolMapperInterface
    {
        throw new \LogicException('Not used in test');
    }

    public function chat(Message ...$messages): Message
    {
        return ($this->chatHandler)();
    }

    public function stream(Message ...$messages): Generator
    {
        return ($this->streamHandler)();
    }

    public function structured(array|Message $messages, string $class, array $response_schema): Message
    {
        return ($this->structuredHandler)();
    }

    public function setHttpClient(HttpClientInterface $client): AIProviderInterface
    {
        return $this;
    }
}
