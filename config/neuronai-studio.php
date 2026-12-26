<?php

$exportPath = env('NEURONAI_STUDIO_EXPORT_PATH', app_path('Neuron'));

return [

    /*
    |--------------------------------------------------------------------------
    | Route Configuration
    |--------------------------------------------------------------------------
    */

    'route_prefix' => env('NEURONAI_STUDIO_ROUTE_PREFIX', 'neuronai-studio'),

    'table_prefix' => env('NEURONAI_STUDIO_TABLE_PREFIX', 'neuronai_studio_'),

    'middleware' => ['web', 'neuronai-studio.locale', 'neuronai-studio.auth'],

    'gate' => 'viewNeuronAIStudio',

    /*
    |--------------------------------------------------------------------------
    | Tenancy (optional)
    |--------------------------------------------------------------------------
    |
    | Disabled by default. When enabled, the host MUST resolve the current
    | tenant via a TenantResolver class (Studio does not read headers or
    | subdomains). HTTP Studio / integrate / MCP / usage abort 403 if no
    | tenant is present.
    |
    | driver = shared   → filter/stamp tenant_id (one database, many tenants)
    | driver = database → no tenant_id scope (e.g. stancl DB-per-tenant)
    |
    */

    'tenancy' => [
        'enabled' => env('NEURONAI_STUDIO_TENANCY', false),
        'driver' => env('NEURONAI_STUDIO_TENANCY_DRIVER', 'shared'),
        'resolver' => env('NEURONAI_STUDIO_TENANCY_RESOLVER'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Locale
    |--------------------------------------------------------------------------
    |
    | Optional override for Studio UI locale. When null/empty, Studio follows
    | the host app locale (App::getLocale). Fallback catalog is always `en`.
    | Supported package catalogs: en, pt_BR.
    |
    */

    'locale' => env('NEURONAI_STUDIO_LOCALE'),

    /*
    |--------------------------------------------------------------------------
    | Stream Adapters (External Integration)
    |--------------------------------------------------------------------------
    |
    | Exposes agents and workflows to external clients (Vercel AI SDK, AG-UI,
    | ...) via dedicated streaming endpoints. These routes are completely
    | separate from the internal Studio playground/harness and only registered
    | when `enabled` is true. The host app controls prefix and middleware
    | (e.g. ['api', 'auth:sanctum']) independently of the Studio UI middleware.
    |
    */

    'stream_adapters' => [
        'enabled' => env('NEURONAI_STUDIO_INTEGRATE_ENABLED', true),
        'route_prefix' => env('NEURONAI_STUDIO_INTEGRATE_PREFIX', 'api/neuronai'),
        'middleware' => ['api'],
        'protocols' => [
            'vercel' => ['enabled' => true],
            'agui' => ['enabled' => true],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Endpoints (Studio → MCP server)
    |--------------------------------------------------------------------------
    |
    | Expose curated tools, toolkits, agents, and workflows as an outbound
    | MCP server over Streamable HTTP. Disabled by default — enable explicitly
    | and create endpoints in Studio before connecting external clients.
    |
    */

    'mcp_endpoints' => [
        'enabled' => env('NEURONAI_STUDIO_MCP_ENDPOINTS_ENABLED', false),
        'route_prefix' => env('NEURONAI_STUDIO_MCP_ENDPOINTS_PREFIX', 'api/neuronai/mcp'),
        'middleware' => ['api'],
        'protocol_version' => '2024-11-05',
        'default_timeout_seconds' => (int) env('NEURONAI_STUDIO_MCP_TOOL_TIMEOUT', 180),
        'session_ttl_seconds' => (int) env('NEURONAI_STUDIO_MCP_SESSION_TTL', 3600),
        'server_name' => env('NEURONAI_STUDIO_MCP_SERVER_NAME', 'NeuronAI Studio'),
        'server_version' => env('NEURONAI_STUDIO_MCP_SERVER_VERSION', '1.0.0'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Export Configuration
    |--------------------------------------------------------------------------
    */

    'export_namespace' => env('NEURONAI_STUDIO_EXPORT_NAMESPACE', 'App\\Neuron'),

    'export_path' => $exportPath,

    /*
    |--------------------------------------------------------------------------
    | CodeGen Feature Flags
    |--------------------------------------------------------------------------
    |
    | Master (enabled) gates CodeGen surfaces. Export writes PHP to disk;
    | preview generates code without writing. Children are only effective when
    | the master flag is on. Defaults are true only when APP_ENV is local.
    |
    */

    'codegen' => [
        'enabled' => env('NEURONAI_STUDIO_CODEGEN_ENABLED', env('APP_ENV') === 'local'),
        'export' => env('NEURONAI_STUDIO_CODEGEN_EXPORT', env('APP_ENV') === 'local'),
        'preview' => env('NEURONAI_STUDIO_CODEGEN_PREVIEW', env('APP_ENV') === 'local'),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Providers
    |--------------------------------------------------------------------------
    |
    | Available providers in the UI. Credentials come from config/neuron.php.
    |
    */

    'providers' => [
        'openai' => [
            'label' => 'OpenAI',
            'models' => [
                'gpt-4o',
                'gpt-4o-mini',
                'gpt-4-turbo',
                'gpt-6-astra',
                'gpt-5.6-sol',
                'gpt-5.6-terra',
                'gpt-5.6-luna',
                'gpt-5',
                'gpt-5-mini',
                'gpt-5-nano',
                'gpt-4.1',
                'gpt-4.1-mini',
                'o3',
                'o4-mini',
            ],
        ],
        'openai-responses' => [
            'label' => 'OpenAI Responses',
            'models' => [
                'gpt-4o',
                'gpt-4o-mini',
                'gpt-4-turbo',
                'gpt-6-astra',
                'gpt-5.6-sol',
                'gpt-5.6-terra',
                'gpt-5.6-luna',
                'gpt-5',
                'gpt-5-mini',
                'gpt-5-nano',
                'gpt-4.1',
                'gpt-4.1-mini',
                'o3',
                'o4-mini',
            ],
        ],
        'anthropic' => [
            'label' => 'Anthropic',
            'models' => [
                'claude-sonnet-4-20250514',
                'claude-3-5-sonnet-20241022',
                'claude-fable-5-1',
                'claude-opus-5',
                'claude-sonnet-5',
                'claude-haiku-4-5-20251001',
                'claude-haiku-4-5',
                'claude-fable-5',
                'claude-opus-4-8',
                'claude-opus-4-7',
                'claude-opus-4-6',
                'claude-opus-4-5',
                'claude-sonnet-4-6',
                'claude-sonnet-4-5',
            ],
        ],
        'gemini' => [
            'label' => 'Gemini',
            'models' => [
                'gemini-3.5-flash',
                'gemini-3.8-flash',
                'gemini-3.7-flash',
                'gemini-3.6-flash',
                'gemini-3.5-flash-lite',
                'gemini-3.1-flash-lite',
                'gemini-3.1-pro-preview',
                'gemini-3-flash-preview',
                'gemini-2.5-pro',
                'gemini-2.5-flash',
                'gemini-2.5-flash-lite',
            ],
        ],
        'yarm-router' => [
            'label' => 'Yarm Router',
            'models' => [
                'yarm-extra-light',
                'yarm-light',
                'yarm-medium',
                'yarm-copilot',
                'yarm-marketing',
                'yarm-code',
            ],
        ],
        'ollama' => [
            'label' => 'Ollama',
            'models' => [
                'llama3.2',
                'llama3.3',
                'llama3.1',
                'mistral',
                'mistral-nemo',
                'qwen2.5',
                'qwen3',
                'gemma3',
                'phi4',
                'deepseek-r1',
            ],
        ],
        'mistral' => [
            'label' => 'Mistral',
            'models' => [
                'mistral-medium-latest',
                'mistral-small-latest',
                'mistral-large-2512',
                'mistral-large-latest',
                'ministral-14b-2512',
                'ministral-8b-2512',
                'ministral-3b-2512',
                'codestral-2508',
                'codestral-latest',
            ],
        ],
        'deepseek' => [
            'label' => 'DeepSeek',
            'models' => [
                'deepseek-v4-pro',
                'deepseek-flash',
                'deepseek-v4-flash',
            ],
        ],
        'cohere' => [
            'label' => 'Cohere',
            'models' => [
                'command-a-plus-05-2026',
                'command-a-03-2025',
                'command-a-reasoning-08-2025',
                'command-a-vision-07-2025',
                'command-a-translate-08-2025',
                'command-r7b-12-2024',
                'command-r-plus-08-2024',
                'command-r-08-2024',
                'north-mini-code-1-0',
                'north-small-translate-1-0',
                'c4ai-aya-expanse-32b',
                'c4ai-aya-vision-32b',
                'tiny-aya-global',
                'tiny-aya-earth',
                'tiny-aya-fire',
                'tiny-aya-water',
            ],
        ],
        'huggingface' => [
            'label' => 'Hugging Face',
            // Inference API ids are org/repo. This is a short stable set, not the Hub.
            'models' => [
                'meta-llama/Llama-3.3-70B-Instruct',
                'meta-llama/Llama-3.1-8B-Instruct',
                'Qwen/Qwen2.5-72B-Instruct',
                'Qwen/Qwen3-32B',
                'mistralai/Mistral-7B-Instruct-v0.3',
                'google/gemma-3-27b-it',
            ],
        ],
    ],

    'default_provider' => env('NEURONAI_STUDIO_DEFAULT_PROVIDER', 'openai'),

    'default_model' => env('NEURONAI_STUDIO_DEFAULT_MODEL', 'gpt-4o-mini'),

    /*
    |--------------------------------------------------------------------------
    | Provider HTTP Retry & Model Fallback
    |--------------------------------------------------------------------------
    |
    | Automatic exponential-backoff retry for transient provider HTTP failures
    | (429/5xx/network) across ProviderRegistry and EmbeddingsFactory. Stream
    | calls only retry before the response body begins streaming.
    |
    | Optional per-provider model fallbacks wrap the resolved AIProviderInterface
    | and trigger only after primary retries are exhausted on a retryable error.
    |
    */

    'retry' => [
        'enabled' => (bool) env('NEURONAI_STUDIO_RETRY_ENABLED', true),
        'max_attempts' => (int) env('NEURONAI_STUDIO_RETRY_MAX_ATTEMPTS', 3),
        'base_delay_ms' => (int) env('NEURONAI_STUDIO_RETRY_BASE_DELAY_MS', 600),
        'max_delay_ms' => (int) env('NEURONAI_STUDIO_RETRY_MAX_DELAY_MS', 5000),
        'status_codes' => [408, 429, 500, 502, 503, 504, 529],
        'retry_network_errors' => (bool) env('NEURONAI_STUDIO_RETRY_NETWORK_ERRORS', true),
        'log_channel' => env('NEURONAI_STUDIO_RETRY_LOG_CHANNEL'),
        'fallback_max_attempts' => (int) env('NEURONAI_STUDIO_RETRY_FALLBACK_MAX_ATTEMPTS', 1),
        'fallbacks' => [
            // 'gemini' => [
            //     'gemini-3.5-flash' => 'gemini-3.5-flash-lite',
            // ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Classifier (System One: TypeSafe or Laya)
    |--------------------------------------------------------------------------
    |
    | Opt-in. Used by the Intent Classifier engine "jev" and by agent
    | difficulty routing. driver=typesafe calls the TypeSafe API and requires
    | TYPESAFE_KEY. driver=laya calls LAYA_URL (a System One endpoint the host
    | already operates). Studio does not start that process. LAYA_KEY is
    | optional. Leave the TypeSafe key empty to keep LLM / single-model
    | behavior. Vault overrides use var:NAME on the node or agent.
    |
    */

    'classifier' => [
        'driver' => env('CLASSIFIER_DRIVER', 'typesafe'),
        'model' => env('TYPESAFE_MODEL', 'jev-latest'),
        'key' => env('TYPESAFE_KEY'),
        'url' => env('LAYA_URL', 'http://127.0.0.1:8000/v1'),
        'laya_key' => env('LAYA_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Media catalogs
    |--------------------------------------------------------------------------
    |
    | Separate from chat `providers`. Each entry's `driver` is the key
    | ProviderRegistry::resolveMedia() instantiates. Agent forms do not read this.
    |
    */

    'media' => [
        'image' => [
            'openai' => [
                'label' => 'OpenAI',
                'driver' => 'openai-image',
                'models' => [
                    'gpt-image-2',
                    'gpt-image-2.5-flare',
                    'gpt-image-2.5-sunburst',
                ],
            ],
            'gemini' => [
                'label' => 'Gemini',
                'driver' => 'gemini-image',
                'models' => [
                    'gemini-3.1-flash-image',
                    'gemini-3.1-flash-lite-image',
                    'gemini-3-pro-image',
                    'gemini-2.5-flash-image',
                ],
            ],
        ],
        'speech' => [
            'openai' => [
                'label' => 'OpenAI',
                'driver' => 'openai-tts',
                'models' => ['gpt-4o-mini-tts', 'tts-1', 'tts-1-hd'],
                'voices' => ['alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer'],
                'default_voice' => 'alloy',
            ],
            'elevenlabs' => [
                'label' => 'ElevenLabs',
                'driver' => 'elevenlabs-tts',
                'models' => ['eleven_multilingual_v2', 'eleven_turbo_v2_5', 'eleven_flash_v2_5'],
                'default_voice' => '',
            ],
            'gemini' => [
                'label' => 'Gemini',
                'driver' => 'gemini-tts',
                'models' => [
                    'gemini-3.1-flash-tts-preview',
                    'gemini-2.5-flash-preview-tts',
                    'gemini-2.5-pro-preview-tts',
                ],
                'voices' => ['Kore', 'Puck', 'Charon', 'Zephyr', 'Fenrir', 'Leda', 'Orus', 'Aoede'],
                'default_voice' => 'Kore',
            ],
        ],
        'transcribe' => [
            'openai' => [
                'label' => 'OpenAI',
                'driver' => 'openai-stt',
                'models' => ['gpt-4o-transcribe', 'gpt-4o-mini-transcribe', 'whisper-1', 'gpt-4o-transcribe-diarize'],
            ],
            'elevenlabs' => [
                'label' => 'ElevenLabs',
                'driver' => 'elevenlabs-stt',
                'models' => ['scribe_v1'],
            ],
            'gemini' => [
                'label' => 'Gemini',
                'driver' => 'gemini-stt',
                'models' => ['gemini-3.5-transcribe'],
            ],
        ],
        'video' => [
            'gemini' => [
                'label' => 'Gemini',
                'driver' => 'gemini-video',
                'models' => ['veo-3.1-generate-preview', 'veo-3.1-lite-generate-preview'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Usage & Cost Estimation
    |--------------------------------------------------------------------------
    |
    | Approximate public list prices for estimated_cost (not invoices). Rates are
    | USD per 1k tokens: cost ≈ (prompt/1000)*prompt_per_1k +
    | (completion/1000)*completion_per_1k. Override after publishing this config.
    | Missing provider/model → cost 0. Ollama defaults to 0 (local).
    |
    | Export routes register when usage.export.enabled is true, independently of
    | stream_adapters.enabled. Null route_prefix / middleware fall back to
    | stream_adapters.route_prefix / stream_adapters.middleware so the host can
    | share one gate without duplicating values.
    |
    */

    'usage' => [
        'currency' => env('NEURONAI_STUDIO_USAGE_CURRENCY', 'USD'),

        'pricing' => [
            'openai' => [
                'gpt-4o-mini' => ['prompt_per_1k' => 0.00015, 'completion_per_1k' => 0.0006],
                'gpt-4o' => ['prompt_per_1k' => 0.0025, 'completion_per_1k' => 0.01],
                'gpt-4-turbo' => ['prompt_per_1k' => 0.01, 'completion_per_1k' => 0.03],
                // Published short-context rates, USD per 1M converted to per 1k.
                'gpt-6-astra' => ['prompt_per_1k' => 0.01, 'completion_per_1k' => 0.05],
                'gpt-5.6-sol' => ['prompt_per_1k' => 0.004, 'completion_per_1k' => 0.02],
            ],
            'openai-responses' => [
                'gpt-4o-mini' => ['prompt_per_1k' => 0.00015, 'completion_per_1k' => 0.0006],
                'gpt-4o' => ['prompt_per_1k' => 0.0025, 'completion_per_1k' => 0.01],
                'gpt-4-turbo' => ['prompt_per_1k' => 0.01, 'completion_per_1k' => 0.03],
                'gpt-6-astra' => ['prompt_per_1k' => 0.01, 'completion_per_1k' => 0.05],
                'gpt-5.6-sol' => ['prompt_per_1k' => 0.004, 'completion_per_1k' => 0.02],
            ],
            'anthropic' => [
                'claude-sonnet-4-20250514' => ['prompt_per_1k' => 0.003, 'completion_per_1k' => 0.015],
                'claude-3-5-sonnet-20241022' => ['prompt_per_1k' => 0.003, 'completion_per_1k' => 0.015],
                'claude-fable-5-1' => ['prompt_per_1k' => 0.01, 'completion_per_1k' => 0.05],
                'claude-fable-5' => ['prompt_per_1k' => 0.01, 'completion_per_1k' => 0.05],
                'claude-opus-5' => ['prompt_per_1k' => 0.005, 'completion_per_1k' => 0.025],
                'claude-opus-4-8' => ['prompt_per_1k' => 0.005, 'completion_per_1k' => 0.025],
                'claude-sonnet-5' => ['prompt_per_1k' => 0.002, 'completion_per_1k' => 0.01],
                'claude-haiku-4-5-20251001' => ['prompt_per_1k' => 0.001, 'completion_per_1k' => 0.005],
                'claude-haiku-4-5' => ['prompt_per_1k' => 0.001, 'completion_per_1k' => 0.005],
            ],
            'gemini' => [
                'gemini-3.5-flash' => ['prompt_per_1k' => 0.0015, 'completion_per_1k' => 0.009],
                'gemini-3.1-pro-preview' => ['prompt_per_1k' => 0.002, 'completion_per_1k' => 0.012],
                'gemini-3-flash-preview' => ['prompt_per_1k' => 0.0005, 'completion_per_1k' => 0.003],
                'gemini-3.1-flash-lite' => ['prompt_per_1k' => 0.00025, 'completion_per_1k' => 0.0015],
                'gemini-2.5-pro' => ['prompt_per_1k' => 0.00125, 'completion_per_1k' => 0.01],
                'gemini-2.5-flash' => ['prompt_per_1k' => 0.0003, 'completion_per_1k' => 0.0025],
                'gemini-2.5-flash-lite' => ['prompt_per_1k' => 0.0001, 'completion_per_1k' => 0.0004],
            ],
            'ollama' => [
                'llama3.2' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'llama3.3' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'llama3.1' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'mistral' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'mistral-nemo' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'qwen2.5' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'qwen3' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'gemma3' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'phi4' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
                'deepseek-r1' => ['prompt_per_1k' => 0, 'completion_per_1k' => 0],
            ],
        ],

        'export' => [
            // Independent of stream_adapters.enabled — host can export without stream protocols.
            'enabled' => env('NEURONAI_STUDIO_USAGE_EXPORT_ENABLED', true),
            // null ⇒ stream_adapters.route_prefix (default api/neuronai)
            'route_prefix' => env('NEURONAI_STUDIO_USAGE_EXPORT_PREFIX'),
            // null ⇒ stream_adapters.middleware (default ['api']); host owns auth.
            'middleware' => null,
        ],

        'events' => [
            // Dispatch RunUsageRecorded on terminal runs when true (separate from export HTTP).
            'enabled' => env('NEURONAI_STUDIO_USAGE_EVENTS_ENABLED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Chat History
    |--------------------------------------------------------------------------
    |
    | Context window for persisted agent test threads. Set ~5-10% below the
    | model limit to leave room for the system prompt and tool payloads.
    |
    */

    'chat_history_context_window' => (int) env('NEURONAI_STUDIO_CHAT_HISTORY_CONTEXT_WINDOW', 150000),

    /*
    |--------------------------------------------------------------------------
    | Memory / summarization
    |--------------------------------------------------------------------------
    |
    | Optional dedicated cheap model for history compaction. When unset, the
    | agent's own provider/model is used. Failures degrade to non-destructive
    | trim (see agent-memory-controls).
    |
    */

    'memory' => [
        'summarizer' => [
            'provider' => env('NEURONAI_STUDIO_SUMMARIZER_PROVIDER'),
            'model' => env('NEURONAI_STUDIO_SUMMARIZER_MODEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    */

    'queue' => env('NEURONAI_STUDIO_QUEUE', 'default'),

    'queue_connection' => env('NEURONAI_STUDIO_QUEUE_CONNECTION'),

    'async_runs_enabled' => env('NEURONAI_STUDIO_ASYNC_RUNS_ENABLED', false),

    'queue_tries' => (int) env('NEURONAI_STUDIO_QUEUE_TRIES', 1),

    'queue_backoff' => (int) env('NEURONAI_STUDIO_QUEUE_BACKOFF', 30),

    /*
    |--------------------------------------------------------------------------
    | Async run progress (SSE tail without Echo)
    |--------------------------------------------------------------------------
    */

    'async_progress' => [
        'enabled' => (bool) env('NEURONAI_STUDIO_ASYNC_PROGRESS_ENABLED', true),
        'ttl' => (int) env('NEURONAI_STUDIO_ASYNC_PROGRESS_TTL', 3600),
        'poll_ms' => (int) env('NEURONAI_STUDIO_ASYNC_PROGRESS_POLL_MS', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Parallel (interpreted fork/join)
    |--------------------------------------------------------------------------
    */

    'parallel' => [
        // sequential | concurrent (Amp fibers when amphp/amp is available)
        'concurrency' => env('NEURONAI_STUDIO_PARALLEL_CONCURRENCY', 'concurrent'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Checkpoints & Persistence
    |--------------------------------------------------------------------------
    |
    | Node-level checkpoints let opt-in nodes (rag, llm, agent, tool with
    | `checkpoint: true`) skip re-execution when a workflow resumes. Results are
    | keyed by trace + node + loop iteration and persisted to the
    | `neuronai_studio_workflow_checkpoints` table. `ttl` (minutes, null = keep
    | forever) drives the `neuronai-studio:checkpoints:purge` command.
    |
    */

    'checkpoints' => [
        'enabled' => (bool) env('NEURONAI_STUDIO_CHECKPOINTS_ENABLED', true),
        'ttl' => env('NEURONAI_STUDIO_CHECKPOINTS_TTL') !== null
            ? (int) env('NEURONAI_STUDIO_CHECKPOINTS_TTL')
            : null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Observability (native Debugger + external monitoring)
    |--------------------------------------------------------------------------
    |
    | Env-first: enabled=true means "auto when credentials/package present".
    | Set enabled=false to force an integration off even if keys exist.
    |
    */

    'observability' => [
        'native_tracing' => (bool) env('NEURONAI_STUDIO_NATIVE_TRACING', true),

        'inspector' => [
            'enabled' => (bool) env('NEURONAI_STUDIO_INSPECTOR_ENABLED', true),
        ],

        'langfuse' => [
            'enabled' => (bool) env('NEURONAI_STUDIO_LANGFUSE_ENABLED', true),
            'public_key' => env('LANGFUSE_PUBLIC_KEY'),
            'secret_key' => env('LANGFUSE_SECRET_KEY'),
            'base_url' => env('LANGFUSE_BASE_URL', env('LANGFUSE_HOST')),
        ],

        'metadata' => [],
        'tags' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Inspector Integration (deprecated alias)
    |--------------------------------------------------------------------------
    |
    | Prefer observability.inspector.enabled. Kept for one release.
    |
    */

    'inspector_enabled' => env('NEURONAI_STUDIO_INSPECTOR_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Tools & Toolkits
    |--------------------------------------------------------------------------
    |
    | Built-in toolkits available in the studio UI. Credentials use env:KEY syntax.
    | allow_builder_tools gates create/edit of PHP Class Builder tools (defaults
    | true only in local). Runtime still resolves exported tools with class_path.
    |
    */

    'allow_builder_tools' => env('NEURONAI_STUDIO_ALLOW_BUILDER_TOOLS', env('APP_ENV') === 'local'),

    'tools' => [
        'calculator' => [
            'type' => 'toolkit',
            'class' => \NeuronAI\Tools\Toolkits\Calculator\CalculatorToolkit::class,
            'label' => 'Calculator',
            'category' => 'builtin',
            'description' => 'Mathematical operations: sum, subtract, multiply, divide, statistics, etc.',
        ],
        'calendar' => [
            'type' => 'toolkit',
            'class' => \NeuronAI\Tools\Toolkits\Calendar\CalendarToolkit::class,
            'label' => 'Calendar',
            'category' => 'builtin',
            'description' => 'Date and time operations, formatting, timezone conversions.',
        ],
    ],

    'tool_scan_paths' => [
        app_path('Neuron/Tools'),
    ],

    'structured_output_scan_paths' => is_dir($exportPath.DIRECTORY_SEPARATOR.'Output')
        ? [$exportPath.DIRECTORY_SEPARATOR.'Output']
        : [],

    'workflow_scan_paths' => [
        app_path('Neuron'),
        app_path('Neuron/Workflows'),
    ],

    'workflow_json_paths' => [
        base_path('workflows'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Templates
    |--------------------------------------------------------------------------
    */

    'templates_enabled' => env('NEURONAI_STUDIO_TEMPLATES_ENABLED', true),

    // Package built-in templates always load from the package source. These paths
    // are optional extras (e.g. app-specific templates in resources/templates/).
    'template_paths' => [
        'agent' => env('NEURONAI_STUDIO_AGENT_TEMPLATE_PATH'),
        'workflow' => env('NEURONAI_STUDIO_WORKFLOW_TEMPLATE_PATH'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Connectors UI
    |--------------------------------------------------------------------------
    |
    | Optional icon URLs for catalog cards (plugins can also ship icon.png).
    |
    */

    'connectors' => [
        'icon_disk' => env('NEURONAI_STUDIO_CONNECTOR_ICON_DISK', 'public'),
        'icons' => [
            'mcp' => [],
            'tools' => [],
            'data_sources' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Plugins (closed catalog)
    |--------------------------------------------------------------------------
    |
    | Host-controlled connector packs (Claude plugin.json + skills + MCP).
    | mode: closed (package catalog + plugins.catalog only) | allowlist (+ allowlist)
    |
    */

    'plugins' => [
        'enabled' => env('NEURONAI_STUDIO_PLUGINS_ENABLED', true),
        'mode' => env('NEURONAI_STUDIO_PLUGINS_MODE', 'closed'),
        'stdio' => env('NEURONAI_STUDIO_PLUGINS_STDIO', false),
        'allowlist' => [],
        'catalog_paths' => [],
        'catalog' => [],
        'github_hosts' => ['github.com'],

        'oauth' => [
            'providers' => [
                'linear' => [
                    'authorization_url' => 'https://linear.app/oauth/authorize',
                    'token_url' => 'https://api.linear.app/oauth/token',
                    'client_id' => env('NEURONAI_STUDIO_OAUTH_LINEAR_CLIENT_ID'),
                    'client_secret' => env('NEURONAI_STUDIO_OAUTH_LINEAR_CLIENT_SECRET'),
                    'access_token_env' => 'LINEAR_API_KEY',
                    'refresh_token_env' => 'LINEAR_REFRESH_TOKEN',
                    'scopes' => ['read', 'write', 'issues:create', 'comments:create'],
                    'pkce' => false,
                ],
                'stripe' => [
                    'authorization_url' => 'https://connect.stripe.com/oauth/authorize',
                    'token_url' => 'https://connect.stripe.com/oauth/token',
                    'client_id' => env('NEURONAI_STUDIO_OAUTH_STRIPE_CLIENT_ID'),
                    'client_secret' => env('NEURONAI_STUDIO_OAUTH_STRIPE_CLIENT_SECRET'),
                    'access_token_env' => 'STRIPE_API_KEY',
                    'refresh_token_env' => 'STRIPE_REFRESH_TOKEN',
                    'scopes' => ['read_write'],
                    'pkce' => false,
                ],
                'hubspot' => [
                    'authorization_url' => 'https://app.hubspot.com/oauth/authorize',
                    'token_url' => 'https://api.hubapi.com/oauth/v1/token',
                    'client_id' => env('NEURONAI_STUDIO_OAUTH_HUBSPOT_CLIENT_ID'),
                    'client_secret' => env('NEURONAI_STUDIO_OAUTH_HUBSPOT_CLIENT_SECRET'),
                    'access_token_env' => 'HUBSPOT_ACCESS_TOKEN',
                    'refresh_token_env' => 'HUBSPOT_REFRESH_TOKEN',
                    'scopes' => [],
                    'pkce' => true,
                ],
                'canva' => [
                    // MCP server OAuth (required for https://mcp.canva.com/mcp). NOT Canva Connect API (OC-… portal apps).
                    'authorization_url' => 'https://mcp.canva.com/authorize',
                    'token_url' => 'https://mcp.canva.com/token',
                    'client_id' => env('NEURONAI_STUDIO_OAUTH_CANVA_CLIENT_ID'),
                    'client_secret' => env('NEURONAI_STUDIO_OAUTH_CANVA_CLIENT_SECRET'),
                    'access_token_env' => 'CANVA_ACCESS_TOKEN',
                    'refresh_token_env' => 'CANVA_REFRESH_TOKEN',
                    'scopes' => [],
                    'pkce' => true,
                ],
                'mercadopago' => [
                    'authorization_url' => 'https://auth.mercadopago.com/authorization',
                    'token_url' => 'https://api.mercadopago.com/oauth/token',
                    'client_id' => env('NEURONAI_STUDIO_OAUTH_MERCADOPAGO_CLIENT_ID'),
                    'client_secret' => env('NEURONAI_STUDIO_OAUTH_MERCADOPAGO_CLIENT_SECRET'),
                    'access_token_env' => 'MERCADOPAGO_ACCESS_TOKEN',
                    'refresh_token_env' => 'MERCADOPAGO_REFRESH_TOKEN',
                    'scopes' => [],
                    'pkce' => false,
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Servers
    |--------------------------------------------------------------------------
    |
    | MCP connectors exposed in the studio. Credentials must use env: references.
    |
    */

    'mcp_servers' => [
        'filesystem' => [
            'label' => 'Filesystem',
            'description' => 'Read and write files via MCP stdio server.',
            'transport' => 'stdio',
            'command' => 'npx',
            'args' => ['-y', '@modelcontextprotocol/server-filesystem', storage_path('app')],
        ],
        'telescope' => [
            'label' => 'Telescope',
            'description' => 'Query Laravel Telescope monitoring data via HTTP MCP.',
            'transport' => 'http',
            'url' => env('TELESCOPE_MCP_URL', 'http://127.0.0.1:8000/telescope/mcp'),
            'token_env' => 'TELESCOPE_MCP_TOKEN',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Stdio Allowlist
    |--------------------------------------------------------------------------
    |
    | Allowed stdio commands for DB-managed MCP servers. Empty = allow all.
    |
    */

    'mcp_stdio_allowlist' => [
        'npx',
        'node',
        'python',
        'python3',
        'uv',
        'uvx',
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Tool Security
    |--------------------------------------------------------------------------
    */

    'webhook_allowed_hosts' => env('NEURONAI_STUDIO_WEBHOOK_ALLOWED_HOSTS', '*'),

    'webhook_timeout' => (int) env('NEURONAI_STUDIO_WEBHOOK_TIMEOUT', 15),

    /*
    |--------------------------------------------------------------------------
    | Invoke Node Hooks
    |--------------------------------------------------------------------------
    |
    | Fail-closed allowlist of FQCNs the canvas `invoke` node may call.
    | Empty = no hooks allowed. Each class must be container-resolvable and
    | implement __invoke(\NeuronAI\Workflow\WorkflowState $state): mixed.
    |
    */

    'invoke_hooks' => [
        // \App\Neuron\Hooks\EnrichLead::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Node Types
    |--------------------------------------------------------------------------
    */

    'node_types' => [
        'start' => [
            'label' => 'Start',
            'icon' => 'play',
            'category' => 'flow',
        ],
        'stop' => [
            'label' => 'Stop',
            'icon' => 'stop',
            'category' => 'flow',
        ],
        'agent' => [
            'label' => 'Agent',
            'icon' => 'bot',
            'category' => 'ai',
            'toolable' => true,
            'tool_exposure' => [
                'slug_prefix' => 'call_agent',
                'default_description' => 'Delegate a task to this specialized agent.',
            ],
        ],
        'llm' => [
            'label' => 'LLM',
            'icon' => 'message-square',
            'category' => 'ai',
        ],
        'intent_classifier' => [
            'label' => 'Intent Classifier',
            'icon' => 'tags',
            'category' => 'ai',
        ],
        'condition' => [
            'label' => 'Condition',
            'icon' => 'git-branch',
            'category' => 'logic',
        ],
        'switch' => [
            'label' => 'Switch',
            'icon' => 'git-merge',
            'category' => 'logic',
        ],
        'set_state' => [
            'label' => 'Set State',
            'icon' => 'database',
            'category' => 'logic',
        ],
        'invoke' => [
            'label' => 'Invoke',
            'icon' => 'code',
            'category' => 'logic',
        ],
        'run_workflow' => [
            'label' => 'Run Workflow',
            'icon' => 'workflow',
            'category' => 'logic',
            'toolable' => true,
            'tool_exposure' => [
                'slug_prefix' => 'run_workflow',
                'default_description' => 'Execute another workflow in this project.',
            ],
        ],
        'tool' => [
            'label' => 'Tool',
            'icon' => 'wrench',
            'category' => 'ai',
        ],
        'skill' => [
            'label' => 'Skill',
            'icon' => 'book-open',
            'category' => 'ai',
        ],
        'rag' => [
            'label' => 'RAG',
            'icon' => 'search',
            'category' => 'ai',
        ],
        'image' => [
            'label' => 'Image',
            'icon' => 'image',
            'category' => 'ai',
        ],
        'speech' => [
            'label' => 'Speech',
            'icon' => 'audio-lines',
            'category' => 'ai',
        ],
        'transcribe' => [
            'label' => 'Transcribe',
            'icon' => 'mic',
            'category' => 'ai',
        ],
        'video' => [
            'label' => 'Video',
            'icon' => 'video',
            'category' => 'ai',
        ],
        'delay' => [
            'label' => 'Delay',
            'icon' => 'clock',
            'category' => 'flow',
        ],
        'mcp' => [
            'label' => 'MCP',
            'icon' => 'plug',
            'category' => 'ai',
        ],
        'human' => [
            'label' => 'Human',
            'icon' => 'message-square',
            'category' => 'flow',
        ],
        'loop' => [
            'label' => 'Loop',
            'icon' => 'repeat',
            'category' => 'logic',
        ],
        'fork' => [
            'label' => 'Fork',
            'icon' => 'git-fork',
            'category' => 'logic',
        ],
        'join' => [
            'label' => 'Join',
            'icon' => 'git-merge',
            'category' => 'logic',
        ],
        'note' => [
            'label' => 'Sticky Note',
            'icon' => 'sticky',
            'category' => 'utilities',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Loop / Cyclic Graph Defaults
    |--------------------------------------------------------------------------
    */

    'loop' => [
        'default_max_steps' => (int) env('NEURONAI_STUDIO_LOOP_DEFAULT_MAX_STEPS', 10),
        'global_max_steps' => (int) env('NEURONAI_STUDIO_LOOP_GLOBAL_MAX_STEPS', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | RAG (Knowledge Bases & Retrieval)
    |--------------------------------------------------------------------------
    |
    | Drivers are pluggable: the packaged default is the zero-infra file store.
    | Register extra vector stores or embeddings providers at runtime via
    | VectorStoreFactory::extend() / EmbeddingsFactory::extend(), or override
    | the lists below. Every knowledge base may pick its own driver/model, so
    | these values only act as defaults.
    |
    */

    'rag' => [

        // Vector store driver used when a knowledge base does not specify one.
        'default_vector_store' => env('NEURONAI_STUDIO_RAG_VECTOR_STORE', 'file'),

        // Root directory for file-based vector stores (one file per knowledge base).
        'storage_path' => env('NEURONAI_STUDIO_RAG_STORAGE_PATH', storage_path('app/neuronai-studio/rag')),

        // Disk + relative path for persisted source files (uploads and pasted text).
        'documents_disk' => env('NEURONAI_STUDIO_RAG_DOCUMENTS_DISK', 'local'),
        'documents_path' => env('NEURONAI_STUDIO_RAG_DOCUMENTS_PATH', 'neuronai-studio/knowledge-documents'),

        // When true, Studio UI queues ingest/reindex jobs instead of running inline.
        'async_ingest' => (bool) env('NEURONAI_STUDIO_RAG_ASYNC_INGEST', true),

        // Vector store drivers surfaced in the UI. Built-in Neuron resolvers cover
        // file/memory plus remote stores. Optional clients (elasticsearch,
        // opensearch, typesense, phpvector) need a composer require — see suggest.
        // Override or add drivers via VectorStoreFactory::extend().
        // `fields` drive the knowledge-base edit form (stored in vector_store_config).
        'vector_stores' => [
            'file' => [
                'label' => 'File (local disk)',
                'description' => 'Persists embeddings to disk. Zero infra, ideal for local/dev.',
                'fields' => [
                    ['key' => 'directory', 'label' => 'Directory (optional)', 'type' => 'text', 'placeholder' => 'Uses rag.storage_path'],
                ],
            ],
            'memory' => [
                'label' => 'In-memory',
                'description' => 'Volatile store, resets each request. Useful for tests.',
                'fields' => [],
            ],
            'pinecone' => [
                'label' => 'Pinecone',
                'description' => 'Managed cloud vector database.',
                'fields' => [
                    ['key' => 'key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'PINECONE_API_KEY'],
                    ['key' => 'index_url', 'label' => 'Index URL', 'type' => 'text', 'required' => true],
                    ['key' => 'namespace', 'label' => 'Namespace', 'type' => 'text', 'default' => '__default__'],
                ],
            ],
            'qdrant' => [
                'label' => 'Qdrant',
                'description' => 'Open-source vector DB. Provide a collection URL.',
                'fields' => [
                    ['key' => 'collection_url', 'label' => 'Collection URL', 'type' => 'text', 'required' => true, 'placeholder' => 'http://localhost:6333/collections/neuron-ai/'],
                    ['key' => 'key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'QDRANT_API_KEY'],
                    ['key' => 'dimension', 'label' => 'Vector Dimension', 'type' => 'number', 'default' => '1024'],
                ],
            ],
            'chroma' => [
                'label' => 'ChromaDB',
                'description' => 'Open-source embedding database.',
                'fields' => [
                    ['key' => 'collection', 'label' => 'Collection', 'type' => 'text', 'required' => true, 'default' => 'neuron-ai'],
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => 'http://localhost:8000'],
                    ['key' => 'key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'CHROMA_API_KEY'],
                    ['key' => 'tenant', 'label' => 'Tenant', 'type' => 'text', 'default' => 'default_tenant'],
                    ['key' => 'database', 'label' => 'Database', 'type' => 'text', 'default' => 'default_database'],
                ],
            ],
            'weaviate' => [
                'label' => 'Weaviate',
                'description' => 'Vector search engine (local or cloud).',
                'fields' => [
                    ['key' => 'collection', 'label' => 'Collection', 'type' => 'text', 'required' => true],
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => 'http://localhost:8080'],
                    ['key' => 'key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'WEAVIATE_API_KEY'],
                ],
            ],
            'meilisearch' => [
                'label' => 'Meilisearch',
                'description' => 'Hybrid search engine used here as a vector store.',
                'fields' => [
                    ['key' => 'index_uid', 'label' => 'Index UID', 'type' => 'text', 'required' => true],
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => 'http://localhost:7700'],
                    ['key' => 'key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'MEILISEARCH_API_KEY'],
                    ['key' => 'embedder', 'label' => 'Embedder', 'type' => 'text', 'default' => 'default'],
                    ['key' => 'dimension', 'label' => 'Vector Dimension', 'type' => 'number', 'default' => '1024'],
                ],
            ],
            'mariadb' => [
                'label' => 'MariaDB',
                'description' => 'MariaDB ≥11.7 VECTOR column. Requires rag_documents table.',
                'fields' => [
                    ['key' => 'connection', 'label' => 'DB Connection', 'type' => 'text', 'placeholder' => 'Uses default connection'],
                    ['key' => 'table', 'label' => 'Table', 'type' => 'text', 'default' => 'rag_documents'],
                ],
            ],
            'elasticsearch' => [
                'label' => 'Elasticsearch',
                'description' => 'Requires composer require elasticsearch/elasticsearch.',
                'package' => 'elasticsearch/elasticsearch',
                'fields' => [
                    ['key' => 'hosts', 'label' => 'Hosts (comma-separated)', 'type' => 'text', 'default' => 'http://localhost:9200'],
                    ['key' => 'api_key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'ELASTICSEARCH_API_KEY'],
                    ['key' => 'index', 'label' => 'Index', 'type' => 'text', 'default' => 'neuron-ai'],
                ],
            ],
            'opensearch' => [
                'label' => 'OpenSearch',
                'description' => 'Requires composer require opensearch-project/opensearch-php.',
                'package' => 'opensearch-project/opensearch-php',
                'fields' => [
                    ['key' => 'base_uri', 'label' => 'Base URI', 'type' => 'text', 'default' => 'http://localhost:9200'],
                    ['key' => 'index', 'label' => 'Index', 'type' => 'text', 'default' => 'neuron-ai'],
                ],
            ],
            'typesense' => [
                'label' => 'Typesense',
                'description' => 'Requires composer require typesense/typesense-php.',
                'package' => 'typesense/typesense-php',
                'fields' => [
                    ['key' => 'api_key_env', 'label' => 'API Key Env', 'type' => 'text', 'default' => 'TYPESENSE_API_KEY'],
                    ['key' => 'host', 'label' => 'Host', 'type' => 'text', 'default' => 'localhost'],
                    ['key' => 'port', 'label' => 'Port', 'type' => 'text', 'default' => '8108'],
                    ['key' => 'protocol', 'label' => 'Protocol', 'type' => 'text', 'default' => 'http'],
                    ['key' => 'collection', 'label' => 'Collection', 'type' => 'text', 'default' => 'neuron-ai'],
                    ['key' => 'vector_dimension', 'label' => 'Vector Dimension', 'type' => 'number', 'default' => '1024'],
                ],
            ],
            'phpvector' => [
                'label' => 'PHPVector',
                'description' => 'Pure-PHP HNSW store. Requires composer require neuron-core/php-vector.',
                'package' => 'neuron-core/php-vector',
                'fields' => [
                    ['key' => 'path', 'label' => 'Database Path', 'type' => 'text', 'placeholder' => 'Auto under rag.storage_path/phpvector'],
                ],
            ],
        ],

        // Embeddings provider used when a knowledge base does not specify one.
        'default_embeddings_provider' => env('NEURONAI_STUDIO_RAG_EMBEDDINGS_PROVIDER', 'openai'),

        // Model used when a knowledge base (and its provider) does not specify one.
        'default_embeddings_model' => env('NEURONAI_STUDIO_RAG_EMBEDDINGS_MODEL', 'text-embedding-3-small'),

        // Embeddings providers surfaced in the UI. `key_env` resolves the API key
        // (falls back to config/neuron.php). `models` is the predefined list; devs
        // may always type a custom model or register a custom provider resolver.
        'embeddings' => [
            'openai' => [
                'label' => 'OpenAI',
                'key_env' => 'OPENAI_API_KEY',
                'default_model' => 'text-embedding-3-small',
                'dimensions' => (int) env('NEURONAI_STUDIO_RAG_OPENAI_DIMENSIONS', 1536),
                'models' => [
                    'text-embedding-3-small',
                    'text-embedding-3-large',
                    'text-embedding-ada-002',
                ],
            ],
            'gemini' => [
                'label' => 'Gemini',
                'key_env' => 'GEMINI_API_KEY',
                'default_model' => 'text-embedding-004',
                'models' => [
                    'text-embedding-004',
                    'gemini-embedding-001',
                    'gemini-embedding-2-preview',
                ],
            ],
            'ollama' => [
                'label' => 'Ollama',
                'url' => env('OLLAMA_URL', 'http://localhost:11434/api'),
                'default_model' => 'nomic-embed-text',
                'models' => [
                    'nomic-embed-text',
                    'mxbai-embed-large',
                    'all-minilm',
                    'bge-m3',
                    'snowflake-arctic-embed',
                ],
            ],
            'voyage' => [
                'label' => 'Voyage',
                'key_env' => 'VOYAGE_API_KEY',
                'default_model' => 'voyage-3-lite',
                'models' => [
                    'voyage-3',
                    'voyage-3-lite',
                    'voyage-finance-2',
                    'voyage-4-large',
                    'voyage-4',
                    'voyage-4-lite',
                    'voyage-code-4',
                    'voyage-law-2',
                    'voyage-3-large',
                    'voyage-3.5',
                    'voyage-3.5-lite',
                    'voyage-code-3',
                    'voyage-multilingual-2',
                ],
            ],
            'cohere' => [
                'label' => 'Cohere',
                'key_env' => 'COHERE_API_KEY',
                'default_model' => 'embed-multilingual-v3.0',
                'models' => [
                    'embed-english-v3.0',
                    'embed-multilingual-v3.0',
                    'embed-v4.0',
                    'embed-english-light-v3.0',
                    'embed-multilingual-light-v3.0',
                ],
            ],
            'mistral' => [
                'label' => 'Mistral',
                'key_env' => 'MISTRAL_API_KEY',
                'default_model' => 'mistral-embed',
                'models' => [
                    'mistral-embed',
                    'codestral-embed',
                ],
            ],
        ],

        // Default retrieval strategy applied when a knowledge base / node omits it.
        'retrieval' => [
            'top_k' => (int) env('NEURONAI_STUDIO_RAG_TOP_K', 5),
            'threshold' => env('NEURONAI_STUDIO_RAG_THRESHOLD') !== null
                ? (float) env('NEURONAI_STUDIO_RAG_THRESHOLD')
                : null,
        ],

        // Default chunking strategy for ingestion (word-based sentence splitter).
        'chunk' => [
            'max_words' => (int) env('NEURONAI_STUDIO_RAG_CHUNK_MAX_WORDS', 200),
            'overlap_words' => (int) env('NEURONAI_STUDIO_RAG_CHUNK_OVERLAP_WORDS', 20),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachments (Studio Chat)
    |--------------------------------------------------------------------------
    */

    'attachments' => [
        'disk' => env('NEURONAI_STUDIO_ATTACHMENTS_DISK', 'local'),
        'path' => env('NEURONAI_STUDIO_ATTACHMENTS_PATH', 'neuronai-studio/attachments'),
        'max_size_kb' => (int) env('NEURONAI_STUDIO_ATTACHMENTS_MAX_KB', 10240),
        'allowed_mimes' => [
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/gif',
            'image/webp',
            'audio/mpeg',
            'audio/wav',
            'audio/ogg',
            'video/mp4',
            'video/webm',
            'application/pdf',
            'text/plain',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Agent Skills (agentskills.io)
    |--------------------------------------------------------------------------
    */

    'skills' => [
        'cover_disk' => env('NEURONAI_STUDIO_SKILLS_COVER_DISK', 'public'),
        'categories' => [
            'programming' => 'Programming',
            'data' => 'Data',
            'automation' => 'Automation',
            'business' => 'Business',
            'design' => 'Design',
            'media' => 'Media',
            'content' => 'Content',
        ],
        'import' => [
            'max_files' => (int) env('NEURONAI_STUDIO_SKILLS_MAX_FILES', 200),
            'max_file_bytes' => (int) env('NEURONAI_STUDIO_SKILLS_MAX_FILE_BYTES', 512_000),
            'max_total_bytes' => (int) env('NEURONAI_STUDIO_SKILLS_MAX_TOTAL_BYTES', 5_000_000),
            'binary_extensions' => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'pdf', 'woff', 'woff2'],
        ],
        'github' => [
            'token' => env('NEURONAI_STUDIO_GITHUB_TOKEN', env('GITHUB_TOKEN')),
            'user_agent' => 'NeuronAI-Studio',
        ],
        'execution' => [
            'enabled' => env('NEURONAI_STUDIO_SKILLS_EXECUTION', env('APP_ENV') === 'local'),
            'timeout_seconds' => (int) env('NEURONAI_STUDIO_SKILLS_EXEC_TIMEOUT', 30),
            'max_output_bytes' => (int) env('NEURONAI_STUDIO_SKILLS_EXEC_MAX_OUTPUT', 65_536),
            'interpreters' => [
                'sh' => env('NEURONAI_STUDIO_SKILLS_BASH', 'bash'),
                'py' => env('NEURONAI_STUDIO_SKILLS_PYTHON', 'python3'),
                'js' => env('NEURONAI_STUDIO_SKILLS_NODE', 'node'),
            ],
            'extensions' => ['sh', 'py', 'js'],
            'require_tool_approval' => (bool) env('NEURONAI_STUDIO_SKILLS_EXEC_APPROVAL', true),
        ],
    ],

];
