<?php

namespace DigitalElvis\NeuronAIStudio\Tests\Runtime\Http;

use DigitalElvis\NeuronAIStudio\Runtime\Http\RetryConfig;
use DigitalElvis\NeuronAIStudio\Runtime\Http\RetryingHttpClient;
use DigitalElvis\NeuronAIStudio\Tests\TestCase;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpMethod;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\HttpClient\StreamInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Stringable;

class RetryingHttpClientTest extends TestCase
{
    public function test_retries_503_then_200_with_two_calls_and_one_wait(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '{"error":"unavailable"}'),
            fn () => new HttpResponse(200, '{"ok":true}'),
        ]);

        $client = $this->makeRetryingClient($inner, [
            'max_attempts' => 3,
            'base_delay_ms' => 600,
            'max_delay_ms' => 5000,
        ], $sleeps);

        $response = $client->request(HttpRequest::post('models/gemini:generateContent', ['hi' => 'there']));

        $this->assertSame(200, $response->statusCode);
        $this->assertSame(['ok' => true], $response->json());
        $this->assertSame(2, $inner->requestCalls);
        $this->assertCount(1, $sleeps);
        $this->assertGreaterThanOrEqual(300, $sleeps[0]);
        $this->assertLessThanOrEqual(600, $sleeps[0]);
    }

    #[DataProvider('nonRetryableClientStatusesProvider')]
    public function test_does_not_retry_client_errors_400_401_403(int $status): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, $status, '{"error":"bad"}'),
            fn () => new HttpResponse(200, '{"ok":true}'),
        ]);

        $client = $this->makeRetryingClient($inner, ['max_attempts' => 3], $sleeps);

        try {
            $client->request(HttpRequest::post('chat/completions'));
            $this->fail('Expected HttpException was not thrown.');
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->response?->statusCode);
        }

        $this->assertSame(1, $inner->requestCalls);
        $this->assertSame([], $sleeps);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function nonRetryableClientStatusesProvider(): array
    {
        return [
            '400' => [400],
            '401' => [401],
            '403' => [403],
        ];
    }

    public function test_exhausts_max_attempts_on_persistent_unavailability(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 503, 'first'),
            fn (HttpRequest $req) => throw $this->httpException($req, 503, 'second'),
            fn (HttpRequest $req) => throw $this->httpException($req, 503, 'third'),
        ]);

        $client = $this->makeRetryingClient($inner, [
            'max_attempts' => 3,
            'base_delay_ms' => 100,
            'max_delay_ms' => 1000,
        ], $sleeps);

        try {
            $client->request(HttpRequest::post('messages'));
            $this->fail('Expected HttpException was not thrown.');
        } catch (HttpException $exception) {
            $this->assertStringContainsString('third', $exception->getMessage());
        }

        $this->assertSame(3, $inner->requestCalls);
        $this->assertCount(2, $sleeps);
    }

    #[DataProvider('retryableStatusesProvider')]
    public function test_retries_all_configured_transient_status_codes(int $status): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, $status, 'transient'),
            fn () => new HttpResponse(200, 'recovered'),
        ]);

        $client = $this->makeRetryingClient($inner, ['max_attempts' => 2], $sleeps);
        $response = $client->request(HttpRequest::post('messages'));

        $this->assertSame(200, $response->statusCode);
        $this->assertSame(2, $inner->requestCalls);
        $this->assertCount(1, $sleeps);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function retryableStatusesProvider(): array
    {
        return [
            '408' => [408],
            '429' => [429],
            '500' => [500],
            '502' => [502],
            '503' => [503],
            '504' => [504],
            '529' => [529],
        ];
    }

    public function test_retries_network_errors_and_respects_flag_when_disabled(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw new HttpException('Connection reset', $req, null),
            fn () => new HttpResponse(200, 'ok'),
        ]);

        $client = $this->makeRetryingClient($inner, ['retry_network_errors' => true], $sleeps);
        $this->assertSame(200, $client->request(HttpRequest::get('health'))->statusCode);
        $this->assertSame(2, $inner->requestCalls);
        $this->assertCount(1, $sleeps);

        $noRetrySleeps = [];
        $innerNoRetry = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw new HttpException('Connection timed out', $req, null),
            fn () => new HttpResponse(200, 'ok'),
        ]);
        $disabledNetworkClient = $this->makeRetryingClient($innerNoRetry, ['retry_network_errors' => false], $noRetrySleeps);

        try {
            $disabledNetworkClient->request(HttpRequest::get('health'));
            $this->fail('Expected network HttpException was not thrown.');
        } catch (HttpException $exception) {
            $this->assertNull($exception->response);
        }

        $this->assertSame(1, $innerNoRetry->requestCalls);
        $this->assertSame([], $noRetrySleeps);
    }

    public function test_retries_non_throwing_http_client_returning_503_then_200(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn () => new HttpResponse(503, '{"error":"overloaded"}'),
            fn () => new HttpResponse(200, '{"ok":true}'),
        ]);

        $client = $this->makeRetryingClient($inner, ['max_attempts' => 3], $sleeps);
        $response = $client->request(HttpRequest::post('chat'));

        $this->assertSame(200, $response->statusCode);
        $this->assertSame(2, $inner->requestCalls);
        $this->assertCount(1, $sleeps);
    }

    public function test_respects_retry_after_seconds_array_case_insensitive_and_http_date_capped(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 429, 'rate limit', ['retry-after' => ['2']]),
            fn (HttpRequest $req) => throw $this->httpException($req, 429, 'rate limit', ['Retry-After' => '30']),
            fn (HttpRequest $req) => throw $this->httpException($req, 429, 'rate limit', ['Retry-After' => gmdate('D, d M Y H:i:s \G\M\T', time() + 10)]),
            fn () => new HttpResponse(200, 'ok'),
        ]);

        $client = $this->makeRetryingClient($inner, [
            'max_attempts' => 4,
            'base_delay_ms' => 100,
            'max_delay_ms' => 5000,
        ], $sleeps);

        $response = $client->request(HttpRequest::post('chat'));

        $this->assertSame(200, $response->statusCode);
        $this->assertSame(4, $inner->requestCalls);
        $this->assertSame([2000, 5000, 5000], $sleeps);
    }

    public function test_exponential_backoff_with_equal_jitter_bounds_and_cap(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '1'),
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '2'),
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '3'),
            fn () => new HttpResponse(200, 'ok'),
        ]);

        $clientMin = new RetryingHttpClient(
            inner: $inner,
            config: RetryConfig::fromConfig([
                'max_attempts' => 4,
                'base_delay_ms' => 600,
                'max_delay_ms' => 1500,
            ]),
            sleeper: function (int $ms) use (&$sleeps): void {
                $sleeps[] = $ms;
            },
            randomInt: static fn (int $min, int $max): int => $min,
        );

        $this->assertSame(200, $clientMin->request(HttpRequest::post('chat'))->statusCode);
        // Attempt 1 cap=600 -> [300,600]; Attempt 2 cap=1200 -> [600,1200]; Attempt 3 cap=min(1500,2400)=1500 -> [750,1500]
        $this->assertSame([300, 600, 750], $sleeps);

        $maxSleeps = [];
        $innerMax = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '1'),
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '2'),
            fn (HttpRequest $req) => throw $this->httpException($req, 503, '3'),
            fn () => new HttpResponse(200, 'ok'),
        ]);

        $clientMax = new RetryingHttpClient(
            inner: $innerMax,
            config: RetryConfig::fromConfig([
                'max_attempts' => 4,
                'base_delay_ms' => 600,
                'max_delay_ms' => 1500,
            ]),
            sleeper: function (int $ms) use (&$maxSleeps): void {
                $maxSleeps[] = $ms;
            },
            randomInt: static fn (int $min, int $max): int => $max,
        );

        $this->assertSame(200, $clientMax->request(HttpRequest::post('chat'))->statusCode);
        $this->assertSame([600, 1200, 1500], $maxSleeps);
    }

    public function test_stream_retries_on_open_and_never_retries_after_body_consumption_starts(): void
    {
        // Case 1: 503 on stream open followed by working stream succeeds
        $sleeps = [];
        $workingStream = new FakeStream(['chunk-1', 'chunk-2']);
        $inner = new ScriptedHttpClient([], [
            fn (HttpRequest $req) => throw $this->httpException($req, 503, 'stream open 503'),
            fn () => $workingStream,
        ]);

        $client = $this->makeRetryingClient($inner, ['max_attempts' => 3], $sleeps);
        $stream = $client->stream(HttpRequest::post('gemini:streamGenerateContent'));

        $this->assertSame('chunk-1', $stream->read(1024));
        $this->assertSame(2, $inner->streamCalls);
        $this->assertCount(1, $sleeps);

        // Case 2: 400 on stream open fails immediately
        $badSleeps = [];
        $badInner = new ScriptedHttpClient([], [
            fn (HttpRequest $req) => throw $this->httpException($req, 400, 'invalid'),
        ]);
        $badClient = $this->makeRetryingClient($badInner, ['max_attempts' => 3], $badSleeps);

        try {
            $badClient->stream(HttpRequest::post('gemini:streamGenerateContent'));
            $this->fail('Expected 400 HttpException');
        } catch (HttpException $e) {
            $this->assertSame(400, $e->response?->statusCode);
        }
        $this->assertSame(1, $badInner->streamCalls);
        $this->assertSame([], $badSleeps);

        // Case 3: Stream opens, yields first chunk, then fails mid-body -> NO retry
        $midSleeps = [];
        $failingStream = new FakeStream(['partial-'], throwOnSecondRead: true);
        $midInner = new ScriptedHttpClient([], [
            fn () => $failingStream,
            fn () => new FakeStream(['should-never-open']),
        ]);
        $midClient = $this->makeRetryingClient($midInner, ['max_attempts' => 3], $midSleeps);

        $opened = $midClient->stream(HttpRequest::post('gemini:streamGenerateContent'));
        $this->assertSame('partial-', $opened->read(1024));

        try {
            $opened->read(1024);
            $this->fail('Expected mid-stream exception');
        } catch (\RuntimeException $e) {
            $this->assertSame('mid-stream disconnect', $e->getMessage());
        }

        $this->assertSame(1, $midInner->streamCalls);
        $this->assertSame([], $midSleeps);
    }

    public function test_skips_retry_for_non_replayable_multipart_resource_body(): void
    {
        $resource = fopen('php://temp', 'r+');
        $this->assertIsResource($resource);

        try {
            $sleeps = [];
            $inner = new ScriptedHttpClient([
                fn (HttpRequest $req) => throw $this->httpException($req, 503, 'transient'),
                fn () => new HttpResponse(200, 'should not happen'),
            ]);

            $client = $this->makeRetryingClient($inner, ['max_attempts' => 3], $sleeps);

            try {
                $client->request(HttpRequest::post('audio/transcriptions', ['file' => $resource, 'model' => 'whisper-1']));
                $this->fail('Expected HttpException was not thrown.');
            } catch (HttpException $exception) {
                $this->assertSame(503, $exception->response?->statusCode);
            }

            $this->assertSame(1, $inner->requestCalls);
            $this->assertSame([], $sleeps);
        } finally {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
    }

    public function test_fluent_mutators_keep_retrying_wrapper_and_forward_to_inner(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn () => new HttpResponse(200, 'ok'),
        ]);

        $client = $this->makeRetryingClient($inner, ['max_attempts' => 3], $sleeps);
        $configured = $client
            ->withBaseUri('https://example.test/v1')
            ->withHeaders(['x-goog-api-key' => 'secret-key'])
            ->withTimeout(15.0);

        $this->assertInstanceOf(RetryingHttpClient::class, $configured);
        $this->assertNotSame($client, $configured);
        $this->assertSame('https://example.test/v1', $inner->baseUri);
        $this->assertSame(['x-goog-api-key' => 'secret-key'], $inner->headers);
        $this->assertSame(15.0, $inner->timeout);
    }

    public function test_disabled_retry_makes_single_call_without_sleeping(): void
    {
        $sleeps = [];
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 503, 'down'),
        ]);

        $client = $this->makeRetryingClient($inner, ['enabled' => false, 'max_attempts' => 3], $sleeps);

        $this->expectException(HttpException::class);
        try {
            $client->request(HttpRequest::post('chat'));
        } finally {
            $this->assertSame(1, $inner->requestCalls);
            $this->assertSame([], $sleeps);
        }
    }

    public function test_logs_warning_with_sanitized_uri_and_no_headers(): void
    {
        $sleeps = [];
        $logger = new ArrayTestLogger;
        $inner = new ScriptedHttpClient([
            fn (HttpRequest $req) => throw $this->httpException($req, 503, 'unavailable'),
            fn () => new HttpResponse(200, 'ok'),
        ]);

        $client = RetryingHttpClient::fromConfig(
            inner: $inner,
            provider: 'gemini',
            config: ['max_attempts' => 3, 'base_delay_ms' => 100, 'max_delay_ms' => 1000],
            sleeper: function (int $ms) use (&$sleeps): void {
                $sleeps[] = $ms;
            },
            randomInt: static fn (int $min, int $max): int => $max,
            logger: $logger,
        );

        $request = new HttpRequest(
            HttpMethod::POST,
            'models/gemini-3.5-flash:streamGenerateContent?key=super-secret-query-token',
            ['x-goog-api-key' => 'secret-header-token', 'Authorization' => 'Bearer secret-bearer'],
            ['contents' => []],
        );

        $this->assertSame(200, $client->request($request)->statusCode);
        $this->assertCount(1, $logger->records);

        $record = $logger->records[0];
        $this->assertSame('warning', $record['level']);
        $this->assertSame('gemini', $record['context']['provider']);
        $this->assertSame('POST', $record['context']['method']);
        $this->assertSame('models/gemini-3.5-flash:streamGenerateContent', $record['context']['uri']);
        $this->assertSame(503, $record['context']['status_code']);
        $this->assertFalse($record['context']['network_error']);
        $this->assertSame(1, $record['context']['attempt']);
        $this->assertSame(3, $record['context']['max_attempts']);
        $this->assertSame(100, $record['context']['delay_ms']);
        $encoded = json_encode($record);
        $this->assertStringNotContainsString('super-secret-query-token', (string) $encoded);
        $this->assertStringNotContainsString('secret-header-token', (string) $encoded);
        $this->assertStringNotContainsString('secret-bearer', (string) $encoded);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<int>  $sleeps
     */
    protected function makeRetryingClient(ScriptedHttpClient $inner, array $config, array &$sleeps): RetryingHttpClient
    {
        return RetryingHttpClient::fromConfig(
            inner: $inner,
            provider: 'test',
            config: array_merge(['base_delay_ms' => 600, 'max_delay_ms' => 5000], $config),
            sleeper: function (int $ms) use (&$sleeps): void {
                $sleeps[] = $ms;
            },
        );
    }

    /**
     * @param  array<string, string|string[]>  $headers
     */
    protected function httpException(HttpRequest $request, int $status, string $body, array $headers = []): HttpException
    {
        return new HttpException(
            "HTTP {$status} error during {$request->method->value} {$request->uri}: {$body}",
            $request,
            new HttpResponse($status, $body, $headers),
        );
    }
}

class ScriptedHttpClient implements HttpClientInterface
{
    public int $requestCalls = 0;

    public int $streamCalls = 0;

    public string $baseUri = '';

    /** @var array<string, string> */
    public array $headers = [];

    public float $timeout = 60.0;

    /**
     * @param  list<callable(HttpRequest): HttpResponse>  $requestHandlers
     * @param  list<callable(HttpRequest): StreamInterface>  $streamHandlers
     */
    public function __construct(
        protected array $requestHandlers = [],
        protected array $streamHandlers = [],
    ) {}

    public function request(HttpRequest $request): HttpResponse
    {
        $index = $this->requestCalls++;
        $handler = $this->requestHandlers[$index] ?? null;
        if ($handler === null) {
            throw new \RuntimeException("Unexpected request call #{$index}");
        }

        return $handler($request);
    }

    public function stream(HttpRequest $request): StreamInterface
    {
        $index = $this->streamCalls++;
        $handler = $this->streamHandlers[$index] ?? null;
        if ($handler === null) {
            throw new \RuntimeException("Unexpected stream call #{$index}");
        }

        return $handler($request);
    }

    public function withBaseUri(string $baseUri): HttpClientInterface
    {
        $this->baseUri = $baseUri;

        return $this;
    }

    public function withHeaders(array $headers): HttpClientInterface
    {
        $this->headers = [...$this->headers, ...$headers];

        return $this;
    }

    public function withTimeout(float $timeout): HttpClientInterface
    {
        $this->timeout = $timeout;

        return $this;
    }
}

class FakeStream implements StreamInterface
{
    protected int $index = 0;

    /**
     * @param  list<string>  $chunks
     */
    public function __construct(
        protected array $chunks,
        protected bool $throwOnSecondRead = false,
    ) {}

    public function eof(): bool
    {
        return $this->index >= count($this->chunks);
    }

    public function read(int $length): string
    {
        if ($this->throwOnSecondRead && $this->index >= 1) {
            throw new \RuntimeException('mid-stream disconnect');
        }

        return $this->chunks[$this->index++] ?? '';
    }

    public function readLine(): string
    {
        return $this->read(4096);
    }

    public function close(): void
    {
        $this->index = count($this->chunks);
    }
}

class ArrayTestLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => (string) $level,
            'message' => (string) $message,
            'context' => $context,
        ];
    }
}
