<?php

namespace DigitalElvis\NeuronAIStudio\Registry;

use Closure;
use DigitalElvis\NeuronAIStudio\Runtime\Http\FallbackAIProvider;
use DigitalElvis\NeuronAIStudio\Runtime\Http\HttpClientFactory;
use DigitalElvis\NeuronAIStudio\Runtime\Http\RetryConfig;
use DigitalElvis\NeuronAIStudio\Support\ProviderParameters;
use DigitalElvis\NeuronAIStudio\Support\StudioTranslator;
use InvalidArgumentException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\Anthropic\Anthropic;
use NeuronAI\Providers\Cohere\Cohere;
use NeuronAI\Providers\Deepseek\Deepseek;
use NeuronAI\Providers\ElevenLabs\ElevenLabsSpeechToText;
use NeuronAI\Providers\ElevenLabs\ElevenLabsTextToSpeech;
use NeuronAI\Providers\Gemini\Audio\GeminiSpeechToText;
use NeuronAI\Providers\Gemini\Audio\GeminiTextToSpeech;
use NeuronAI\Providers\Gemini\Gemini;
use NeuronAI\Providers\Gemini\Image\GeminiImage;
use NeuronAI\Providers\Gemini\Video\GeminiVideo;
use NeuronAI\Providers\HuggingFace\HuggingFace;
use NeuronAI\Providers\Mistral\Mistral;
use NeuronAI\Providers\Ollama\Ollama;
use NeuronAI\Providers\OpenAI\Audio\OpenAISpeechToText;
use NeuronAI\Providers\OpenAI\Audio\OpenAITextToSpeech;
use NeuronAI\Providers\OpenAI\Image\OpenAIImage;
use NeuronAI\Providers\OpenAI\OpenAI;
use NeuronAI\Providers\OpenAI\Responses\OpenAIResponses;
use NeuronAI\Providers\OpenAILike;

class ProviderRegistry
{
    public function __construct(
        protected ?HttpClientFactory $httpClients = null,
    ) {}

    /**
     * Replace the base HTTP client factory (e.g. swap GuzzleHttpClient for AmpHttpClient).
     *
     * @param  ?Closure(string, array<string, mixed>): HttpClientInterface  $factory
     */
    public function createHttpClientUsing(?Closure $factory): static
    {
        $this->httpClientFactory()->createUsing($factory);

        return $this;
    }

    /**
     * Append a decorator invoked after the built-in RetryingHttpClient wrapper.
     *
     * @param  Closure(HttpClientInterface, string, array<string, mixed>): HttpClientInterface  $decorator
     */
    public function extendHttpClient(Closure $decorator): static
    {
        $this->httpClientFactory()->extend($decorator);

        return $this;
    }

    /** @return array<string, array{label: string, models: array}> */
    public function all(): array
    {
        return config('neuronai-studio.providers', []);
    }

    public function labels(): array
    {
        return collect($this->all())
            ->mapWithKeys(fn (array $config, string $key) => [
                $key => StudioTranslator::get(
                    'registry.providers.'.$key,
                    $config['label'] ?? $key
                ),
            ])
            ->all();
    }

    public function modelsFor(string $provider): array
    {
        return config("neuronai-studio.providers.{$provider}.models", []);
    }

    /** @param  array<string, mixed>  $parameters */
    public function resolve(string $provider, ?string $model = null, array $parameters = [], ?string $keyOverride = null): AIProviderInterface
    {
        $config = config("neuron.provider.{$provider}");

        if (! is_array($config) || ! array_key_exists('model', $config)) {
            throw new InvalidArgumentException(
                "AI provider [{$provider}] is not configured. Publish config/neuron.php and set credentials in .env."
            );
        }

        if ($model !== null) {
            $config['model'] = $model;
        }

        if ($parameters !== []) {
            $base = is_array($config['parameters'] ?? null) ? $config['parameters'] : [];
            $config['parameters'] = ProviderParameters::merge($provider, $base, $parameters);
        }

        if ($keyOverride !== null && $keyOverride !== '') {
            $resolved = app(\DigitalElvis\NeuronAIStudio\Runtime\ConfigValueResolver::class)->resolve($keyOverride);
            $config['key'] = is_string($resolved) ? $resolved : (string) $resolved;
        }

        $this->assertProviderConfigured($provider, $config);

        $primary = $this->makeProvider($provider, $config);

        $retry = RetryConfig::fromConfig();
        $fallbackModels = $retry->enabled
            ? $retry->fallbackModelsFor($provider, (string) $config['model'])
            : [];

        if ($fallbackModels === []) {
            return $primary;
        }

        $entries = [];
        foreach ($fallbackModels as $fallbackModel) {
            $entries[] = [
                'provider' => $provider,
                'model' => $fallbackModel,
                'resolver' => function () use ($provider, $config, $fallbackModel, $retry): AIProviderInterface {
                    $fallbackConfig = $config;
                    $fallbackConfig['model'] = $fallbackModel;
                    if (! isset($fallbackConfig['httpClient']) || ! $fallbackConfig['httpClient'] instanceof HttpClientInterface) {
                        $fallbackConfig['httpClient'] = $this->makeHttpClient(
                            $provider,
                            $fallbackConfig,
                            $retry->withMaxAttempts($retry->fallbackMaxAttempts),
                        );
                    }

                    return $this->makeProvider($provider, $fallbackConfig);
                },
            ];
        }

        return new FallbackAIProvider(
            primary: $primary,
            primaryProviderName: $provider,
            primaryModel: (string) $config['model'],
            fallbacks: $entries,
            config: $retry,
        );
    }

    /**
     * Resolve an image, speech, transcription, or video driver.
     *
     * @param  array<string, mixed>  $constructor  Named constructor args (voice, voiceId, language, output_format, parameters, timeoutSeconds).
     */
    public function resolveMedia(string $driver, ?string $model = null, array $constructor = [], ?string $keyOverride = null): AIProviderInterface
    {
        $config = config("neuron.provider.{$driver}");

        if (! is_array($config) || ! array_key_exists('model', $config)) {
            throw new InvalidArgumentException(
                "AI provider [{$driver}] is not configured. Publish config/neuron.php and set credentials in .env."
            );
        }

        if ($model !== null && $model !== '') {
            $config['model'] = $model;
        }

        foreach ($constructor as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $config[$name] = $value;
        }

        if ($keyOverride !== null && $keyOverride !== '') {
            $resolved = app(\DigitalElvis\NeuronAIStudio\Runtime\ConfigValueResolver::class)->resolve($keyOverride);
            $config['key'] = is_string($resolved) ? $resolved : (string) $resolved;
        }

        $this->assertProviderConfigured($driver, $config);

        return $this->makeProvider($driver, $config);
    }

    /** @param array<string, mixed> $config */
    protected function assertProviderConfigured(string $provider, array $config): void
    {
        if (! array_key_exists('key', $config)) {
            return;
        }

        $key = $config['key'];

        if ($key !== null && $key !== '') {
            return;
        }

        $envHint = match ($provider) {
            'openai', 'openai-responses', 'openai-tts', 'openai-stt', 'openai-image' => 'OPENAI_KEY',
            'anthropic' => 'ANTHROPIC_KEY',
            'gemini', 'gemini-image', 'gemini-tts', 'gemini-stt', 'gemini-video' => 'GEMINI_KEY',
            'mistral' => 'MISTRAL_KEY',
            'deepseek' => 'DEEPSEEK_KEY',
            'huggingface' => 'HUGGINGFACE_KEY',
            'cohere' => 'COHERE_KEY',
            'yarm-router' => 'NEURON_ROUTER_KEY',
            'elevenlabs-tts', 'elevenlabs-stt' => 'ELEVENLABS_KEY',
            default => 'the provider key in config/neuron.php',
        };

        throw new InvalidArgumentException(
            "AI provider [{$provider}] is not configured. Set {$envHint} in your .env file, "
            .'or choose a different provider in the node settings.',
        );
    }

    /** @param array<string, mixed> $config */
    protected function makeHttpClient(string $provider, array $config, ?RetryConfig $retryOverride = null): HttpClientInterface
    {
        return $this->httpClientFactory()->make($provider, $config, $retryOverride);
    }

    protected function httpClientFactory(): HttpClientFactory
    {
        if ($this->httpClients !== null) {
            return $this->httpClients;
        }

        if (function_exists('app') && app()->bound(HttpClientFactory::class)) {
            return app(HttpClientFactory::class);
        }

        return $this->httpClients = new HttpClientFactory;
    }

    /** @param array<string, mixed> $config */
    protected function makeProvider(string $provider, array $config): AIProviderInterface
    {
        $config['httpClient'] = $this->makeHttpClient($provider, $config);

        return match ($provider) {
            'yarm-router' => $this->makeYarmRouterProvider($config),
            'anthropic' => new Anthropic(...$config),
            'openai' => new OpenAI(...$config),
            'openai-responses' => new OpenAIResponses(...$config),
            'gemini' => new Gemini(...$config),
            'ollama' => new Ollama(...$config),
            'mistral' => new Mistral(...$config),
            'deepseek' => new Deepseek(...$config),
            'huggingface' => new HuggingFace(...$config),
            'cohere' => new Cohere(...$config),
            'openai-image' => new OpenAIImage(...$config),
            'openai-tts' => new OpenAITextToSpeech(...$config),
            'openai-stt' => new OpenAISpeechToText(...$config),
            'elevenlabs-tts' => new ElevenLabsTextToSpeech(...$config),
            'elevenlabs-stt' => new ElevenLabsSpeechToText(...$config),
            'gemini-image' => new GeminiImage(...$config),
            'gemini-tts' => new GeminiTextToSpeech(...$config),
            'gemini-stt' => new GeminiSpeechToText(...$config),
            'gemini-video' => new GeminiVideo(...$config),
            default => throw new InvalidArgumentException(
                "Unsupported AI provider [{$provider}]. Add support in ProviderRegistry or choose a configured provider."
            ),
        };
    }

    /**
     * Yarm Router is a self-hosted OpenAI-compatible gateway. The base URI is read from
     * config (neuron.provider.yarm-router.url), so each host points it at its own router.
     *
     * @param  array<string, mixed>  $config
     */
    protected function makeYarmRouterProvider(array $config): OpenAILike
    {
        $url = $config['url'] ?? null;

        if (! is_string($url) || $url === '') {
            throw new InvalidArgumentException(
                'AI provider [yarm-router] needs a router URL. Set NINEROUTER_URL in .env or neuron.provider.yarm-router.url in config/neuron.php.'
            );
        }

        return new OpenAILike(
            baseUri: $url,
            key: (string) $config['key'],
            model: (string) $config['model'],
            parameters: is_array($config['parameters'] ?? null) ? $config['parameters'] : [],
            httpClient: $config['httpClient'] ?? null,
        );
    }
}
