<?php

namespace DigitalElvis\NeuronAIStudio\Tests\Runtime\Http;

use DigitalElvis\NeuronAIStudio\Models\KnowledgeBase;
use DigitalElvis\NeuronAIStudio\Registry\ProviderRegistry;
use DigitalElvis\NeuronAIStudio\Runtime\Http\HttpClientFactory;
use DigitalElvis\NeuronAIStudio\Runtime\Http\RetryingHttpClient;
use DigitalElvis\NeuronAIStudio\Runtime\Rag\EmbeddingsFactory;
use DigitalElvis\NeuronAIStudio\Tests\TestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as PsrResponse;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\HttpClient\GuzzleHttpClient;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\HttpClient\StreamInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

class HttpClientFactoryTest extends TestCase
{
    protected function tearDown(): void
    {
        app(HttpClientFactory::class)->clearExtensions();

        parent::tearDown();
    }

    public function test_provider_registry_injects_retrying_http_client_for_chat_and_media_providers(): void
    {
        config([
            'neuron.provider.gemini.key' => 'test-gemini-key',
            'neuron.provider.openai.key' => 'test-openai-key',
            'neuron.provider.anthropic.key' => 'test-anthropic-key',
            'neuron.provider.mistral.key' => 'test-mistral-key',
            'neuron.provider.deepseek.key' => 'test-deepseek-key',
            'neuron.provider.cohere.key' => 'test-cohere-key',
            'neuron.provider.huggingface.key' => 'test-hf-key',
            'neuron.provider.openai-responses.key' => 'test-openai-key',
            'neuron.provider.openai-image.key' => 'test-openai-key',
            'neuron.provider.gemini-image.key' => 'test-gemini-key',
        ]);

        $registry = app(ProviderRegistry::class);

        // Note: HuggingFace has an upstream uninitialized $baseUri bug in neuron-ai 3.17.0.
        foreach (['gemini', 'openai', 'openai-responses', 'anthropic', 'ollama', 'mistral', 'deepseek', 'cohere'] as $name) {
            $provider = $registry->resolve($name);
            $this->assertInstanceOf(RetryingHttpClient::class, $provider->getHttpClient(), "Failed asserting RetryingHttpClient for [{$name}]");
        }

        $this->assertInstanceOf(RetryingHttpClient::class, app(HttpClientFactory::class)->make('huggingface'));

        foreach (['openai-image', 'gemini-image'] as $mediaDriver) {
            $provider = $registry->resolveMedia($mediaDriver);
            $this->assertInstanceOf(RetryingHttpClient::class, $provider->getHttpClient(), "Failed asserting RetryingHttpClient for media [{$mediaDriver}]");
        }
    }

    #[DataProvider('realProvidersRecoveryProvider')]
    public function test_real_providers_recover_from_503_via_guzzle_mock_handler(string $providerKey, array $successPayload): void
    {
        config([
            'neuron.provider.gemini.key' => 'test-gemini-key',
            'neuron.provider.openai.key' => 'test-openai-key',
            'neuron.provider.anthropic.key' => 'test-anthropic-key',
            'neuronai-studio.retry.base_delay_ms' => 0,
            'neuronai-studio.retry.max_delay_ms' => 0,
        ]);

        $history = [];
        $mock = new MockHandler([
            new PsrResponse(503, ['Content-Type' => 'application/json'], '{"error":"temporarily unavailable"}'),
            new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode($successPayload, JSON_THROW_ON_ERROR)),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        app(HttpClientFactory::class)->createUsing(
            fn (): HttpClientInterface => new GuzzleHttpClient(handler: $stack),
        );

        $provider = app(ProviderRegistry::class)->resolve($providerKey);
        $reply = $provider->chat(new UserMessage('ping'));

        $this->assertSame('ok', $reply->getContent());
        $this->assertCount(2, $history);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function realProvidersRecoveryProvider(): array
    {
        return [
            'gemini' => [
                'gemini',
                ['candidates' => [['content' => ['parts' => [['text' => 'ok']]], 'finishReason' => 'STOP']]],
            ],
            'openai' => [
                'openai',
                ['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'ok']]]],
            ],
            'anthropic' => [
                'anthropic',
                ['content' => [['type' => 'text', 'text' => 'ok']], 'stop_reason' => 'end_turn'],
            ],
            'ollama' => [
                'ollama',
                ['message' => ['role' => 'assistant', 'content' => 'ok'], 'done_reason' => 'stop'],
            ],
        ];
    }

    public function test_distinct_base_clients_prevent_header_and_base_uri_bleed_between_providers(): void
    {
        config([
            'neuron.provider.openai.key' => 'openai-secret-key',
            'neuron.provider.gemini.key' => 'gemini-secret-key',
        ]);

        $registry = app(ProviderRegistry::class);

        $openai = $registry->resolve('openai');
        $gemini = $registry->resolve('gemini');

        /** @var RetryingHttpClient $openaiRetrying */
        $openaiRetrying = $openai->getHttpClient();
        /** @var RetryingHttpClient $geminiRetrying */
        $geminiRetrying = $gemini->getHttpClient();

        /** @var GuzzleHttpClient $openaiBase */
        $openaiBase = $openaiRetrying->getInner();
        /** @var GuzzleHttpClient $geminiBase */
        $geminiBase = $geminiRetrying->getInner();

        $this->assertNotSame($openaiBase, $geminiBase);

        $headersProp = new ReflectionProperty(GuzzleHttpClient::class, 'customHeaders');
        $baseUriProp = new ReflectionProperty(GuzzleHttpClient::class, 'baseUri');

        $openaiHeaders = $headersProp->getValue($openaiBase);
        $geminiHeaders = $headersProp->getValue($geminiBase);

        $this->assertArrayNotHasKey('x-goog-api-key', $openaiHeaders);
        $this->assertArrayNotHasKey('Authorization', $geminiHeaders);
        $this->assertSame('https://api.openai.com/v1', $baseUriProp->getValue($openaiBase));
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models', $baseUriProp->getValue($geminiBase));
    }

    public function test_extension_hooks_and_explicit_http_client_override(): void
    {
        config(['neuron.provider.openai.key' => 'test-openai-key']);

        $seenProviders = [];
        $registry = app(ProviderRegistry::class);

        $registry
            ->createHttpClientUsing(function (string $provider): HttpClientInterface {
                return new MarkerHttpClient($provider);
            })
            ->extendHttpClient(function (HttpClientInterface $client, string $provider) use (&$seenProviders): HttpClientInterface {
                $seenProviders[] = $provider;

                return new DecoratingHttpClient($client);
            });

        $provider = $registry->resolve('openai');
        $client = $provider->getHttpClient();

        $this->assertSame(['openai'], $seenProviders);
        $this->assertInstanceOf(DecoratingHttpClient::class, $client);
        $this->assertInstanceOf(RetryingHttpClient::class, $client->inner);
        $this->assertInstanceOf(MarkerHttpClient::class, $client->inner->getInner());

        // Explicit config['httpClient'] bypasses factory wrapping untouched
        $explicit = new MarkerHttpClient('explicit');
        config(['neuron.provider.openai.httpClient' => $explicit]);

        $explicitProvider = $registry->resolve('openai');
        $this->assertSame($explicit, $explicitProvider->getHttpClient());
    }

    public function test_embeddings_factory_injects_retrying_http_client_and_respects_extensions(): void
    {
        config([
            'neuron.provider.openai.key' => 'test-openai-key',
            'neuron.provider.gemini.key' => 'test-gemini-key',
        ]);

        $seen = [];
        app(HttpClientFactory::class)->extend(function (HttpClientInterface $client, string $provider, array $config) use (&$seen): HttpClientInterface {
            $seen[] = [$provider, $config['embeddings'] ?? false];

            return $client;
        });

        $factory = app(EmbeddingsFactory::class);

        foreach (['openai', 'gemini', 'ollama'] as $driver) {
            $kb = new KnowledgeBase([
                'name' => "KB {$driver}",
                'slug' => "kb-{$driver}",
                'embeddings_provider' => $driver,
                'embeddings_model' => 'text-embedding-3-small',
            ]);

            $embeddings = $factory->make($kb);
            $httpProp = new ReflectionProperty($embeddings, 'httpClient');
            $this->assertInstanceOf(RetryingHttpClient::class, $httpProp->getValue($embeddings));
        }

        $this->assertSame([
            ['openai', true],
            ['gemini', true],
            ['ollama', true],
        ], $seen);
    }
}

class MarkerHttpClient implements HttpClientInterface
{
    public function __construct(public string $tag) {}

    public function request(HttpRequest $request): HttpResponse
    {
        return new HttpResponse(200, '{}');
    }

    public function stream(HttpRequest $request): StreamInterface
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
}

class DecoratingHttpClient implements HttpClientInterface
{
    public function __construct(public HttpClientInterface $inner) {}

    public function request(HttpRequest $request): HttpResponse
    {
        return $this->inner->request($request);
    }

    public function stream(HttpRequest $request): StreamInterface
    {
        return $this->inner->stream($request);
    }

    public function withBaseUri(string $baseUri): HttpClientInterface
    {
        $this->inner = $this->inner->withBaseUri($baseUri);

        return $this;
    }

    public function withHeaders(array $headers): HttpClientInterface
    {
        $this->inner = $this->inner->withHeaders($headers);

        return $this;
    }

    public function withTimeout(float $timeout): HttpClientInterface
    {
        $this->inner = $this->inner->withTimeout($timeout);

        return $this;
    }
}
