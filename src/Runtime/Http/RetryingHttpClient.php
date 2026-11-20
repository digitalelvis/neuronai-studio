<?php

namespace DigitalElvis\NeuronAIStudio\Runtime\Http;

use Closure;
use Fiber;
use LogicException;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\HttpClient\StreamInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * HttpClientInterface decorator that retries transient failures (429/5xx/529/network)
 * using exponential backoff with equal jitter and Retry-After support.
 */
class RetryingHttpClient implements HttpClientInterface
{
    /**
     * @param  ?Closure(int): void  $sleeper  Receives delay in milliseconds.
     * @param  ?Closure(int, int): int  $randomInt  Receives ($min, $max) bounds for jitter.
     */
    public function __construct(
        protected HttpClientInterface $inner,
        protected RetryConfig $config,
        protected ?string $provider = null,
        protected ?Closure $sleeper = null,
        protected ?Closure $randomInt = null,
        protected ?LoggerInterface $logger = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $config
     * @param  ?Closure(int): void  $sleeper
     * @param  ?Closure(int, int): int  $randomInt
     */
    public static function fromConfig(
        HttpClientInterface $inner,
        ?string $provider = null,
        ?array $config = null,
        ?Closure $sleeper = null,
        ?Closure $randomInt = null,
        ?LoggerInterface $logger = null,
    ): self {
        return new self(
            inner: $inner,
            config: RetryConfig::fromConfig($config),
            provider: $provider,
            sleeper: $sleeper,
            randomInt: $randomInt,
            logger: $logger,
        );
    }

    public function getInner(): HttpClientInterface
    {
        return $this->inner;
    }

    public function getConfig(): RetryConfig
    {
        return $this->config;
    }

    public function request(HttpRequest $request): HttpResponse
    {
        if (! $this->shouldAttemptRetries($request)) {
            return $this->inner->request($request);
        }

        $maxAttempts = $this->config->maxAttempts;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $this->inner->request($request);

                if ($attempt < $maxAttempts && $this->config->isRetryableStatus($response->statusCode)) {
                    $delayMs = $this->computeDelayMs($attempt, $response->headers);
                    $this->logRetry(
                        $request,
                        $attempt,
                        $maxAttempts,
                        $delayMs,
                        $response->statusCode,
                        false,
                        "HTTP {$response->statusCode} response",
                    );
                    $this->sleep($delayMs);

                    continue;
                }

                return $response;
            } catch (HttpException $exception) {
                if ($attempt >= $maxAttempts || ! $this->config->isRetryableException($exception)) {
                    throw $exception;
                }

                $delayMs = $this->computeDelayMs($attempt, $exception->response?->headers ?? []);
                $this->logRetry(
                    $request,
                    $attempt,
                    $maxAttempts,
                    $delayMs,
                    $exception->response?->statusCode,
                    $exception->response === null,
                    $exception->getMessage(),
                );
                $this->sleep($delayMs);
            }
        }

        throw new LogicException('Retry loop exhausted unexpectedly.');
    }

    public function stream(HttpRequest $request): StreamInterface
    {
        if (! $this->shouldAttemptRetries($request)) {
            return $this->inner->stream($request);
        }

        $maxAttempts = $this->config->maxAttempts;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                // Retry only before StreamInterface is returned so body chunks cannot duplicate.
                return $this->inner->stream($request);
            } catch (HttpException $exception) {
                if ($attempt >= $maxAttempts || ! $this->config->isRetryableException($exception)) {
                    throw $exception;
                }

                $delayMs = $this->computeDelayMs($attempt, $exception->response?->headers ?? []);
                $this->logRetry(
                    $request,
                    $attempt,
                    $maxAttempts,
                    $delayMs,
                    $exception->response?->statusCode,
                    $exception->response === null,
                    $exception->getMessage(),
                );
                $this->sleep($delayMs);
            }
        }

        throw new LogicException('Retry loop exhausted unexpectedly.');
    }

    public function withBaseUri(string $baseUri): static
    {
        $clone = clone $this;
        $clone->inner = $this->inner->withBaseUri($baseUri);

        return $clone;
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function withHeaders(array $headers): static
    {
        $clone = clone $this;
        $clone->inner = $this->inner->withHeaders($headers);

        return $clone;
    }

    public function withTimeout(float $timeout): static
    {
        $clone = clone $this;
        $clone->inner = $this->inner->withTimeout($timeout);

        return $clone;
    }

    protected function shouldAttemptRetries(HttpRequest $request): bool
    {
        return $this->config->enabled
            && $this->config->maxAttempts > 1
            && ! $this->hasNonReplayableResource($request);
    }

    /**
     * Multipart requests containing PHP stream resources (e.g. fopen in STT drivers)
     * cannot be safely replayed because Guzzle closes the stream after the first send.
     */
    protected function hasNonReplayableResource(HttpRequest $request): bool
    {
        if (! is_array($request->body)) {
            return false;
        }

        foreach ($request->body as $value) {
            if (is_resource($value)) {
                return true;
            }

            if (is_array($value) && isset($value['contents']) && is_resource($value['contents'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string|string[]>  $headers
     */
    protected function computeDelayMs(int $attempt, array $headers): int
    {
        $retryAfterMs = $this->parseRetryAfterMs($headers);
        if ($retryAfterMs !== null) {
            return $retryAfterMs;
        }

        $exponent = min(20, max(0, $attempt - 1));
        $capped = (int) min(
            (float) $this->config->maxDelayMs,
            (float) $this->config->baseDelayMs * (2 ** $exponent),
        );

        if ($capped <= 0) {
            return 0;
        }

        // Equal jitter keeps waits in [capped/2, capped] to avoid sub-millisecond stampedes.
        $half = intdiv($capped, 2);
        $span = $capped - $half;
        $jitter = $span > 0
            ? ($this->randomInt !== null ? (int) ($this->randomInt)(0, $span) : random_int(0, $span))
            : 0;

        return min($this->config->maxDelayMs, max(0, $half + $jitter));
    }

    /**
     * @param  array<string, string|string[]>  $headers
     */
    protected function parseRetryAfterMs(array $headers): ?int
    {
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) !== 'retry-after') {
                continue;
            }

            $raw = is_array($value) ? trim((string) ($value[0] ?? '')) : trim((string) $value);
            if ($raw === '') {
                return null;
            }

            if (is_numeric($raw)) {
                $seconds = (float) $raw;
                if ($seconds <= 0) {
                    return 0;
                }

                return min($this->config->maxDelayMs, (int) ceil($seconds * 1000));
            }

            $timestamp = strtotime($raw);
            if ($timestamp === false) {
                return null;
            }

            $diffSeconds = $timestamp - time();
            if ($diffSeconds <= 0) {
                return 0;
            }

            return min($this->config->maxDelayMs, $diffSeconds * 1000);
        }

        return null;
    }

    protected function sleep(int $delayMs): void
    {
        if ($delayMs <= 0) {
            return;
        }

        if ($this->sleeper !== null) {
            ($this->sleeper)($delayMs);

            return;
        }

        // Yield cooperatively inside Amp Fibers (e.g. ConcurrentBranchScheduler) instead of blocking the loop.
        if (Fiber::getCurrent() !== null && function_exists('Amp\\delay')) {
            \Amp\delay($delayMs / 1000);

            return;
        }

        usleep($delayMs * 1000);
    }

    protected function logRetry(
        HttpRequest $request,
        int $attempt,
        int $maxAttempts,
        int $delayMs,
        ?int $statusCode,
        bool $networkError,
        string $errorMessage,
    ): void {
        try {
            $logger = $this->config->resolveLogger($this->logger);
            if ($logger === null) {
                return;
            }

            $sanitizedUri = strtok($request->uri, '?');

            $logger->warning('NeuronAI Studio retrying transient provider HTTP error', [
                'provider' => $this->provider,
                'method' => $request->method->value,
                'uri' => $sanitizedUri !== false ? $sanitizedUri : $request->uri,
                'status_code' => $statusCode,
                'network_error' => $networkError,
                'attempt' => $attempt,
                'max_attempts' => $maxAttempts,
                'delay_ms' => $delayMs,
                'error' => RetryConfig::truncateError($errorMessage),
            ]);
        } catch (Throwable) {
            // Logging failures must never interrupt inference retries.
        }
    }
}
