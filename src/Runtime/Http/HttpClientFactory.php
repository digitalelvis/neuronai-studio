<?php

namespace DigitalElvis\NeuronAIStudio\Runtime\Http;

use Closure;
use NeuronAI\HttpClient\GuzzleHttpClient;
use NeuronAI\HttpClient\HttpClientInterface;

/**
 * Builds per-provider HttpClientInterface instances wrapped with retry policy
 * and optional host extensions (`createUsing` / `extend`).
 */
class HttpClientFactory
{
    /** @var ?Closure(string, array<string, mixed>): HttpClientInterface */
    protected ?Closure $baseFactory = null;

    /** @var list<Closure(HttpClientInterface, string, array<string, mixed>): HttpClientInterface> */
    protected array $decorators = [];

    /**
     * Replace the base HTTP client factory (e.g. swap GuzzleHttpClient for AmpHttpClient
     * or customize Guzzle HandlerStack/options). Retry wrapping still applies on top.
     *
     * @param  ?Closure(string, array<string, mixed>): HttpClientInterface  $factory
     */
    public function createUsing(?Closure $factory): self
    {
        $this->baseFactory = $factory;

        return $this;
    }

    /**
     * Append a decorator invoked after the built-in RetryingHttpClient wrapper.
     *
     * @param  Closure(HttpClientInterface, string, array<string, mixed>): HttpClientInterface  $decorator
     */
    public function extend(Closure $decorator): self
    {
        $this->decorators[] = $decorator;

        return $this;
    }

    public function clearExtensions(): self
    {
        $this->baseFactory = null;
        $this->decorators = [];

        return $this;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function make(string $provider, array $config = [], ?RetryConfig $retryOverride = null): HttpClientInterface
    {
        if (isset($config['httpClient']) && $config['httpClient'] instanceof HttpClientInterface) {
            return $config['httpClient'];
        }

        // Fresh instance per provider: GuzzleHttpClient mutates baseUri and customHeaders in-place.
        $client = $this->baseFactory !== null
            ? ($this->baseFactory)($provider, $config)
            : new GuzzleHttpClient;

        $retry = $retryOverride ?? RetryConfig::fromConfig();
        if ($retry->enabled && $retry->maxAttempts > 1) {
            $client = new RetryingHttpClient($client, $retry, $provider);
        }

        foreach ($this->decorators as $decorator) {
            $client = $decorator($client, $provider, $config);
        }

        return $client;
    }
}
