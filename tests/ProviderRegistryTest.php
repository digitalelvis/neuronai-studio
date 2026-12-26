<?php

namespace DigitalElvis\NeuronAIStudio\Tests;

use DigitalElvis\NeuronAIStudio\Registry\ProviderRegistry;
use NeuronAI\Providers\Gemini\Gemini;
use NeuronAI\Providers\OpenAILike;
use ReflectionProperty;

class ProviderRegistryTest extends TestCase
{
    public function test_resolve_uses_requested_model_instead_of_config_default(): void
    {
        config([
            'neuron.provider.gemini' => [
                'key' => 'test-gemini-key',
                'model' => 'gemini-3-pro-preview',
                'parameters' => [],
            ],
        ]);

        $provider = app(ProviderRegistry::class)->resolve('gemini', 'gemini-3.5-flash');

        $this->assertInstanceOf(Gemini::class, $provider);

        $model = (new ReflectionProperty(Gemini::class, 'model'))->getValue($provider);

        $this->assertSame('gemini-3.5-flash', $model);
    }

    public function test_resolve_without_model_uses_config_default(): void
    {
        $provider = app(ProviderRegistry::class)->resolve('openai');

        $this->assertSame('gpt-4o-mini', (new ReflectionProperty($provider::class, 'model'))->getValue($provider));
    }

    public function test_chat_catalog_keeps_the_existing_first_model_of_each_provider(): void
    {
        $this->assertSame('gpt-4o', config('neuronai-studio.providers.openai.models')[0]);
        $this->assertSame('claude-sonnet-4-20250514', config('neuronai-studio.providers.anthropic.models')[0]);
        $this->assertSame('gemini-3.5-flash', config('neuronai-studio.providers.gemini.models')[0]);
        $this->assertSame('llama3.2', config('neuronai-studio.providers.ollama.models')[0]);
        $this->assertContains('gpt-6-astra', config('neuronai-studio.providers.openai.models'));
        $this->assertContains('claude-fable-5-1', config('neuronai-studio.providers.anthropic.models'));
        $this->assertArrayNotHasKey('gemini-3.1-pro-preview-customtools', array_flip(config('neuronai-studio.providers.gemini.models')));
    }

    public function test_resolve_throws_when_provider_key_is_missing(): void
    {
        config([
            'neuron.provider.openai' => [
                'key' => null,
                'model' => 'gpt-4o-mini',
                'parameters' => [],
            ],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('OPENAI_KEY');

        app(ProviderRegistry::class)->resolve('openai', 'gpt-4o-mini');
    }

    public function test_yarm_router_resolves_to_openai_like_with_configured_base_uri_and_combo_model(): void
    {
        config([
            'neuron.provider.yarm-router' => [
                'url' => 'https://router.example.test/v1',
                'key' => 'test-router-key',
                'model' => 'yarm-medium',
                'parameters' => [],
            ],
        ]);

        $provider = app(ProviderRegistry::class)->resolve('yarm-router');

        $this->assertInstanceOf(OpenAILike::class, $provider);
        $this->assertSame('https://router.example.test/v1', (new ReflectionProperty(OpenAILike::class, 'baseUri'))->getValue($provider));
        $this->assertSame('yarm-medium', (new ReflectionProperty(OpenAILike::class, 'model'))->getValue($provider));
    }

    public function test_yarm_router_model_override_uses_requested_combo(): void
    {
        config([
            'neuron.provider.yarm-router' => [
                'url' => 'https://router.example.test/v1',
                'key' => 'test-router-key',
                'model' => 'yarm-medium',
                'parameters' => [],
            ],
        ]);

        $provider = app(ProviderRegistry::class)->resolve('yarm-router', 'yarm-copilot');

        $this->assertSame('yarm-copilot', (new ReflectionProperty(OpenAILike::class, 'model'))->getValue($provider));
    }

    public function test_yarm_router_throws_when_url_is_missing(): void
    {
        config([
            'neuron.provider.yarm-router' => [
                'url' => null,
                'key' => 'test-router-key',
                'model' => 'yarm-medium',
                'parameters' => [],
            ],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('NINEROUTER_URL');

        app(ProviderRegistry::class)->resolve('yarm-router');
    }

    public function test_yarm_router_throws_when_key_is_missing_and_names_the_env_var(): void
    {
        config([
            'neuron.provider.yarm-router' => [
                'url' => 'https://router.example.test/v1',
                'key' => null,
                'model' => 'yarm-medium',
                'parameters' => [],
            ],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('NEURON_ROUTER_KEY');

        app(ProviderRegistry::class)->resolve('yarm-router');
    }

    public function test_yarm_router_catalog_lists_the_team_combos(): void
    {
        $this->assertSame('Yarm Router', config('neuronai-studio.providers.yarm-router.label'));
        $this->assertSame(
            ['yarm-extra-light', 'yarm-light', 'yarm-medium', 'yarm-copilot', 'yarm-marketing', 'yarm-code'],
            config('neuronai-studio.providers.yarm-router.models'),
        );
    }
}
