<?php

namespace DigitalElvis\NeuronAIStudio\Runtime\Http;

use Illuminate\Container\Container;
use NeuronAI\Exceptions\HttpException;
use Psr\Log\LoggerInterface;

/**
 * Immutable retry and model-fallback policy parsed from `neuronai-studio.retry`.
 */
class RetryConfig
{
    /** @var list<int> */
    public const DEFAULT_STATUS_CODES = [408, 429, 500, 502, 503, 504, 529];

    /**
     * @param  list<int>  $statusCodes
     * @param  array<string, array<string, list<string>>>  $fallbacks
     */
    public function __construct(
        public readonly bool $enabled = true,
        public readonly int $maxAttempts = 3,
        public readonly int $baseDelayMs = 600,
        public readonly int $maxDelayMs = 5000,
        public readonly array $statusCodes = self::DEFAULT_STATUS_CODES,
        public readonly bool $retryNetworkErrors = true,
        public readonly ?string $logChannel = null,
        public readonly int $fallbackMaxAttempts = 1,
        public readonly array $fallbacks = [],
    ) {}

    /**
     * @param  array<string, mixed>|null  $raw
     */
    public static function fromConfig(?array $raw = null): self
    {
        if ($raw === null) {
            $container = Container::getInstance();
            $raw = ($container !== null && $container->bound('config') && function_exists('config'))
                ? (array) config('neuronai-studio.retry', [])
                : [];
        }

        $statusCodes = self::DEFAULT_STATUS_CODES;
        if (array_key_exists('status_codes', $raw) && is_array($raw['status_codes'])) {
            $filtered = array_filter(
                $raw['status_codes'],
                static fn (mixed $code): bool => is_numeric($code) && (int) $code > 0,
            );
            $statusCodes = array_values(array_unique(array_map('intval', $filtered)));
        }

        $logChannel = $raw['log_channel'] ?? null;
        $logChannel = is_string($logChannel) && trim($logChannel) !== ''
            ? trim($logChannel)
            : null;

        return new self(
            enabled: (bool) ($raw['enabled'] ?? true),
            maxAttempts: max(1, (int) ($raw['max_attempts'] ?? 3)),
            baseDelayMs: max(0, (int) ($raw['base_delay_ms'] ?? 600)),
            maxDelayMs: max(0, (int) ($raw['max_delay_ms'] ?? 5000)),
            statusCodes: $statusCodes,
            retryNetworkErrors: (bool) ($raw['retry_network_errors'] ?? true),
            logChannel: $logChannel,
            fallbackMaxAttempts: max(1, (int) ($raw['fallback_max_attempts'] ?? 1)),
            fallbacks: self::normalizeFallbacks($raw['fallbacks'] ?? []),
        );
    }

    public function isRetryableStatus(?int $statusCode): bool
    {
        return $statusCode !== null && in_array($statusCode, $this->statusCodes, true);
    }

    public function isRetryableException(HttpException $exception): bool
    {
        if ($exception->response !== null) {
            return $this->isRetryableStatus($exception->response->statusCode);
        }

        return $this->retryNetworkErrors;
    }

    /**
     * @return list<string>
     */
    public function fallbackModelsFor(string $provider, string $model): array
    {
        $targets = $this->fallbacks[$provider][$model] ?? [];

        return array_values(array_filter(
            $targets,
            static fn (string $target): bool => $target !== '' && $target !== $model,
        ));
    }

    public function withMaxAttempts(int $maxAttempts): self
    {
        return new self(
            enabled: $this->enabled,
            maxAttempts: max(1, $maxAttempts),
            baseDelayMs: $this->baseDelayMs,
            maxDelayMs: $this->maxDelayMs,
            statusCodes: $this->statusCodes,
            retryNetworkErrors: $this->retryNetworkErrors,
            logChannel: $this->logChannel,
            fallbackMaxAttempts: $this->fallbackMaxAttempts,
            fallbacks: $this->fallbacks,
        );
    }

    public function resolveLogger(?LoggerInterface $explicit = null): ?LoggerInterface
    {
        if ($explicit !== null) {
            return $explicit;
        }

        $container = Container::getInstance();
        if ($container === null || ! $container->bound('log')) {
            return null;
        }

        $manager = $container->make('log');

        if ($this->logChannel !== null && is_object($manager) && method_exists($manager, 'channel')) {
            $channel = $manager->channel($this->logChannel);

            return $channel instanceof LoggerInterface ? $channel : null;
        }

        return $manager instanceof LoggerInterface ? $manager : null;
    }

    public static function truncateError(string $message, int $maxLength = 300): string
    {
        // Strip URI query parameters (e.g. ?key=...) and bearer tokens embedded in exception messages.
        $sanitized = preg_replace('/(?<=\S)\?[^\s:]*=[^\s:]*/', '', trim($message)) ?? trim($message);
        $sanitized = preg_replace('/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [REDACTED]', $sanitized) ?? $sanitized;

        if (mb_strlen($sanitized) <= $maxLength) {
            return $sanitized;
        }

        return mb_substr($sanitized, 0, max(0, $maxLength - 3)).'...';
    }

    /**
     * @return array<string, array<string, list<string>>>
     */
    protected static function normalizeFallbacks(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];

        foreach ($raw as $provider => $models) {
            if (! is_string($provider) || trim($provider) === '' || ! is_array($models)) {
                continue;
            }

            $providerKey = trim($provider);

            foreach ($models as $sourceModel => $targets) {
                if (! is_string($sourceModel) || trim($sourceModel) === '') {
                    continue;
                }

                $targetList = self::normalizeTargetList($targets);
                if ($targetList !== []) {
                    $normalized[$providerKey][trim($sourceModel)] = $targetList;
                }
            }
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    protected static function normalizeTargetList(mixed $targets): array
    {
        $items = is_array($targets) ? $targets : (is_string($targets) ? [$targets] : []);
        $seen = [];

        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }

            $trimmed = trim($item);
            if ($trimmed === '' || isset($seen[$trimmed])) {
                continue;
            }

            $seen[$trimmed] = true;
        }

        return array_keys($seen);
    }
}
