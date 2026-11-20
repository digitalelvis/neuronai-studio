<?php

namespace DigitalElvis\NeuronAIStudio\Runtime\Http;

use Closure;
use Generator;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\MessageMapperInterface;
use NeuronAI\Providers\ToolMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * AIProviderInterface decorator that falls back to secondary models when the
 * primary model exhausts transient HTTP retries.
 */
class FallbackAIProvider implements AIProviderInterface
{
    public const FALLBACK_METADATA_KEY = 'studio_fallback';

    protected bool $hasSystemPrompt = false;

    protected ?string $systemPromptText = null;

    protected bool $hasTools = false;

    /** @var array<int, mixed> */
    protected array $tools = [];

    /**
     * @param  list<array{provider: string, model: string, resolver: Closure(): AIProviderInterface}>  $fallbacks
     */
    public function __construct(
        protected AIProviderInterface $primary,
        protected string $primaryProviderName,
        protected string $primaryModel,
        protected array $fallbacks,
        protected RetryConfig $config,
        protected ?LoggerInterface $logger = null,
    ) {}

    public function getPrimary(): AIProviderInterface
    {
        return $this->primary;
    }

    public function systemPrompt(?string $prompt): AIProviderInterface
    {
        $this->hasSystemPrompt = true;
        $this->systemPromptText = $prompt;
        $this->primary->systemPrompt($prompt);

        return $this;
    }

    public function setTools(array $tools): AIProviderInterface
    {
        $this->hasTools = true;
        $this->tools = $tools;
        $this->primary->setTools($tools);

        return $this;
    }

    public function messageMapper(): MessageMapperInterface
    {
        return $this->primary->messageMapper();
    }

    public function toolPayloadMapper(): ToolMapperInterface
    {
        return $this->primary->toolPayloadMapper();
    }

    public function setHttpClient(HttpClientInterface $client): AIProviderInterface
    {
        $this->primary->setHttpClient($client);

        return $this;
    }

    public function chat(Message ...$messages): Message
    {
        return $this->executeWithFallback(
            fn (AIProviderInterface $provider): Message => $provider->chat(...$messages),
            'chat',
        );
    }

    public function stream(Message ...$messages): Generator
    {
        $yielded = false;

        try {
            $stream = $this->primary->stream(...$messages);

            foreach ($stream as $chunk) {
                $yielded = true;
                yield $chunk;
            }

            return $stream->getReturn();
        } catch (HttpException $exception) {
            if ($yielded || ! $this->config->isRetryableException($exception) || $this->fallbacks === []) {
                throw $exception;
            }

            $lastException = $exception;

            foreach ($this->fallbacks as $entry) {
                $this->logFallback($entry, $lastException, 'stream');
                $fallbackYielded = false;

                try {
                    $provider = $this->configureFallback(($entry['resolver'])());
                    $fallbackStream = $provider->stream(...$messages);

                    foreach ($fallbackStream as $chunk) {
                        $fallbackYielded = true;
                        yield $chunk;
                    }

                    /** @var Message $final */
                    $final = $fallbackStream->getReturn();

                    return $this->stampFallbackMetadata($final, $entry, $lastException);
                } catch (HttpException $fallbackException) {
                    if ($fallbackYielded) {
                        throw $fallbackException;
                    }

                    $lastException = $fallbackException;

                    if (! $this->config->isRetryableException($fallbackException)) {
                        throw $fallbackException;
                    }
                }
            }

            throw $lastException;
        }
    }

    /**
     * @param  Message|Message[]  $messages
     * @param  array<string, mixed>  $response_schema
     */
    public function structured(array|Message $messages, string $class, array $response_schema): Message
    {
        return $this->executeWithFallback(
            fn (AIProviderInterface $provider): Message => $provider->structured($messages, $class, $response_schema),
            'structured',
        );
    }

    /**
     * @param  Closure(AIProviderInterface): Message  $invoke
     */
    protected function executeWithFallback(Closure $invoke, string $operation): Message
    {
        try {
            return $invoke($this->primary);
        } catch (HttpException $exception) {
            if (! $this->config->isRetryableException($exception) || $this->fallbacks === []) {
                throw $exception;
            }

            $lastException = $exception;

            foreach ($this->fallbacks as $entry) {
                $this->logFallback($entry, $lastException, $operation);

                try {
                    $provider = $this->configureFallback(($entry['resolver'])());
                    $response = $invoke($provider);

                    return $this->stampFallbackMetadata($response, $entry, $lastException);
                } catch (HttpException $fallbackException) {
                    $lastException = $fallbackException;

                    if (! $this->config->isRetryableException($fallbackException)) {
                        throw $fallbackException;
                    }
                }
            }

            throw $lastException;
        }
    }

    protected function configureFallback(AIProviderInterface $provider): AIProviderInterface
    {
        if ($this->hasSystemPrompt) {
            $provider->systemPrompt($this->systemPromptText);
        }

        if ($this->hasTools) {
            $provider->setTools($this->tools);
        }

        return $provider;
    }

    /**
     * @param  array{provider: string, model: string, resolver: Closure(): AIProviderInterface}  $entry
     */
    protected function stampFallbackMetadata(Message $message, array $entry, HttpException $exception): Message
    {
        $message->addMetadata(self::FALLBACK_METADATA_KEY, [
            'from_provider' => $this->primaryProviderName,
            'from_model' => $this->primaryModel,
            'provider' => $entry['provider'],
            'model' => $entry['model'],
            'status_code' => $exception->response?->statusCode,
            'network_error' => $exception->response === null,
        ]);

        return $message;
    }

    /**
     * @param  array{provider: string, model: string, resolver: Closure(): AIProviderInterface}  $entry
     */
    protected function logFallback(array $entry, HttpException $exception, string $operation): void
    {
        try {
            $logger = $this->config->resolveLogger($this->logger);
            if ($logger === null) {
                return;
            }

            $logger->warning('NeuronAI Studio falling back to secondary provider model', [
                'from_provider' => $this->primaryProviderName,
                'from_model' => $this->primaryModel,
                'to_provider' => $entry['provider'],
                'to_model' => $entry['model'],
                'operation' => $operation,
                'status_code' => $exception->response?->statusCode,
                'network_error' => $exception->response === null,
                'error' => RetryConfig::truncateError($exception->getMessage()),
            ]);
        } catch (Throwable) {
            // Logging failures must never interrupt fallback execution.
        }
    }
}
