<?php

namespace DigitalElvis\NeuronAIStudio;

use DigitalElvis\NeuronAIStudio\Commands\EvalSuiteCommand;
use DigitalElvis\NeuronAIStudio\Commands\EvaluationsCommand;
use DigitalElvis\NeuronAIStudio\Commands\ExportCommand;
use DigitalElvis\NeuronAIStudio\Commands\InstallCommand;
use DigitalElvis\NeuronAIStudio\Commands\InstallObservabilityCommand;
use DigitalElvis\NeuronAIStudio\Commands\MakeToolCommand;
use DigitalElvis\NeuronAIStudio\Commands\PurgeCheckpointsCommand;
use DigitalElvis\NeuronAIStudio\Http\Middleware\AuthenticateMcpEndpoint;
use DigitalElvis\NeuronAIStudio\Http\Middleware\EnsureNeuronAIStudioAuthorized;
use DigitalElvis\NeuronAIStudio\Http\Middleware\EnsureStudioTenant;
use DigitalElvis\NeuronAIStudio\Http\Middleware\SetStudioLocale;
use DigitalElvis\NeuronAIStudio\Tenancy\NullTenantResolver;
use DigitalElvis\NeuronAIStudio\Tenancy\TenantResolver;
use DigitalElvis\NeuronAIStudio\McpServer\McpInvocationRecorder;
use DigitalElvis\NeuronAIStudio\McpServer\McpToolCatalog;
use DigitalElvis\NeuronAIStudio\McpServer\McpToolInvoker;
use DigitalElvis\NeuronAIStudio\McpServer\StreamableHttpHandler;
use DigitalElvis\NeuronAIStudio\Registry\McpRegistry;
use DigitalElvis\NeuronAIStudio\Registry\NodeTypeRegistry;
use DigitalElvis\NeuronAIStudio\Registry\OutputClassRegistry;
use DigitalElvis\NeuronAIStudio\Registry\ProviderRegistry;
use DigitalElvis\NeuronAIStudio\Registry\ToolRegistry;
use DigitalElvis\NeuronAIStudio\Runtime\Checkpoint\CheckpointService;
use DigitalElvis\NeuronAIStudio\Runtime\Http\HttpClientFactory;
use DigitalElvis\NeuronAIStudio\Runtime\McpToolResolver;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\CheckpointingExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\Rag\DocumentIngestService;
use DigitalElvis\NeuronAIStudio\Runtime\Rag\EmbeddingsFactory;
use DigitalElvis\NeuronAIStudio\Runtime\Rag\RagRetrievalService;
use DigitalElvis\NeuronAIStudio\Runtime\Rag\VectorStoreFactory;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\AgentNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\ConditionNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\DelayNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\ForkNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\HumanNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\InvokeNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\JoinNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\LoopNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\IntentClassifierNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\LlmNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\MediaNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\NodeExecutorRegistry;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\McpNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\RagNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\RunWorkflowNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\SetStateNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\SkillNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillArchiveImporter;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillCatalogInjector;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillFileReader;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillGitHubImporter;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillParser;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillPathPolicy;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillRepository;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillResolver;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillRuntime;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\SkillScriptSandbox;
use DigitalElvis\NeuronAIStudio\Runtime\Skills\StudioSkillRuntime;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\StartNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\StopNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\SwitchNodeExecutor;
use DigitalElvis\NeuronAIStudio\Runtime\NodeExecutors\ToolNodeExecutor;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class NeuronAIStudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/neuron.php', 'neuron');
        $this->mergeConfigFrom(__DIR__.'/../config/neuronai-studio.php', 'neuronai-studio');

        $this->app->singleton(NodeTypeRegistry::class, function () {
            return new NodeTypeRegistry;
        });

        $this->app->singleton(HttpClientFactory::class, function () {
            return new HttpClientFactory;
        });

        $this->app->singleton(ProviderRegistry::class, function ($app) {
            return new ProviderRegistry($app->make(HttpClientFactory::class));
        });

        $this->app->singleton(ToolRegistry::class, function () {
            return new ToolRegistry;
        });

        $this->app->singleton(OutputClassRegistry::class, function () {
            return new OutputClassRegistry;
        });

        $this->app->singleton(McpRegistry::class, function () {
            return new McpRegistry;
        });

        $this->app->singleton(McpToolResolver::class, function ($app) {
            return new McpToolResolver($app->make(McpRegistry::class));
        });

        $this->app->singleton(McpToolCatalog::class, function ($app) {
            return new McpToolCatalog($app->make(Support\ToolSchemaInspector::class));
        });

        $this->app->singleton(McpToolInvoker::class, function ($app) {
            return new McpToolInvoker(
                $app->make(McpToolCatalog::class),
                $app->make(Runtime\ToolResolver::class),
                $app->make(Runtime\AgentRunner::class),
                $app->make(Runtime\WorkflowRunner::class),
                $app->make(McpInvocationRecorder::class),
            );
        });

        $this->app->singleton(StreamableHttpHandler::class, function ($app) {
            return new StreamableHttpHandler(
                $app->make(McpToolCatalog::class),
                $app->make(McpToolInvoker::class),
            );
        });

        $this->app->singleton(NodeExecutorRegistry::class, function ($app) {
            return new NodeExecutorRegistry;
        });

        $this->app->singleton(CheckpointService::class, function () {
            return new CheckpointService;
        });

        $this->app->singleton(EmbeddingsFactory::class, function ($app) {
            return new EmbeddingsFactory($app->make(HttpClientFactory::class));
        });

        $this->app->singleton(VectorStoreFactory::class, function () {
            return new VectorStoreFactory;
        });

        $this->app->singleton(RagRetrievalService::class, function ($app) {
            return new RagRetrievalService(
                $app->make(EmbeddingsFactory::class),
                $app->make(VectorStoreFactory::class),
            );
        });

        $this->app->singleton(DocumentIngestService::class, function ($app) {
            return new DocumentIngestService(
                $app->make(EmbeddingsFactory::class),
                $app->make(VectorStoreFactory::class),
            );
        });

        $this->app->singleton(Registry\TemplateRegistry::class, function () {
            return new Registry\TemplateRegistry;
        });

        $this->app->singleton(Integration\StreamAdapterRegistry::class, function () {
            return new Integration\StreamAdapterRegistry;
        });

        $this->app->singleton('neuronai-studio', function ($app) {
            return new NeuronAIStudioManager(
                $app->make(NodeTypeRegistry::class),
                $app->make(ProviderRegistry::class),
            );
        });

        $this->app->singleton(TenantResolver::class, function ($app) {
            $class = config('neuronai-studio.tenancy.resolver');

            if (is_string($class) && $class !== '' && is_a($class, TenantResolver::class, true)) {
                return $app->make($class);
            }

            return new NullTenantResolver;
        });

        $this->app->singleton(SkillParser::class);
        $this->app->singleton(SkillRepository::class);
        $this->app->singleton(SkillResolver::class);
        $this->app->singleton(SkillCatalogInjector::class);
        $this->app->singleton(SkillPathPolicy::class);
        $this->app->singleton(SkillFileReader::class);
        $this->app->singleton(SkillScriptSandbox::class);
        $this->app->singleton(SkillArchiveImporter::class);
        $this->app->singleton(SkillGitHubImporter::class);
        $this->app->singleton(SkillRuntime::class, StudioSkillRuntime::class);
        $this->app->singleton(StudioSkillRuntime::class);
    }

    public function boot(): void
    {
        $this->registerPublishing();
        $this->registerRoutes();
        $this->registerMiddleware();
        $this->registerGate();
        $this->registerNodeTypes();
        $this->registerLivewireComponents();
        $this->registerCommands();
        $this->registerViews();
        $this->registerTranslations();
    }

    protected function registerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/neuron.php' => config_path('neuron.php'),
            ], 'neuron-config');

            $this->publishes([
                __DIR__.'/../config/neuronai-studio.php' => config_path('neuronai-studio.php'),
            ], 'neuronai-studio-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'neuronai-studio-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/neuronai-studio'),
            ], 'neuronai-studio-views');

            $this->publishes([
                __DIR__.'/../lang' => lang_path('vendor/neuronai-studio'),
            ], 'neuronai-studio-lang');

            $this->publishes([
                __DIR__.'/../stubs/evaluation.php.stub' => base_path('evaluation.php'),
            ], 'neuronai-studio-evaluation');

            $this->publishes([
                __DIR__.'/../stubs/evaluator.stub' => app_path('Evaluators/ExampleAgentEvaluator.php'),
            ], 'neuronai-studio-evaluator');

            $this->publishes([
                __DIR__.'/../resources/css' => public_path('vendor/neuronai-studio/css'),
                __DIR__.'/../resources/js/canvas' => public_path('vendor/neuronai-studio/js/canvas'),
                __DIR__.'/../resources/js/dist' => public_path('vendor/neuronai-studio/js/dist'),
            ], 'neuronai-studio-assets');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function registerRoutes(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        if (config('neuronai-studio.stream_adapters.enabled', false)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/integration.php');
        }

        if (config('neuronai-studio.mcp_endpoints.enabled', false)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/mcp.php');
        }

        if (config('neuronai-studio.usage.export.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/usage.php');
        }
    }

    protected function registerMiddleware(): void
    {
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('neuronai-studio.auth', EnsureNeuronAIStudioAuthorized::class);
        $router->aliasMiddleware('neuronai-studio.locale', SetStudioLocale::class);
        $router->aliasMiddleware('neuronai-studio.tenant', EnsureStudioTenant::class);
        $router->aliasMiddleware('neuronai-studio.mcp-endpoint', AuthenticateMcpEndpoint::class);
    }

    protected function registerGate(): void
    {
        $gateName = config('neuronai-studio.gate', 'viewNeuronAIStudio');

        $this->app->afterResolving(Gate::class, function (Gate $gate) use ($gateName) {
            $gate->define($gateName, function ($user = null) {
                if (app()->environment('local')) {
                    return true;
                }

                return $user !== null;
            });
        });
    }

    protected function registerNodeTypes(): void
    {
        $registry = $this->app->make(NodeTypeRegistry::class);
        $executors = $this->app->make(NodeExecutorRegistry::class);

        $types = [
            'start' => StartNodeExecutor::class,
            'stop' => StopNodeExecutor::class,
            'agent' => AgentNodeExecutor::class,
            'llm' => LlmNodeExecutor::class,
            'image' => MediaNodeExecutor::class,
            'speech' => MediaNodeExecutor::class,
            'transcribe' => MediaNodeExecutor::class,
            'video' => MediaNodeExecutor::class,
            'intent_classifier' => IntentClassifierNodeExecutor::class,
            'condition' => ConditionNodeExecutor::class,
            'switch' => SwitchNodeExecutor::class,
            'set_state' => SetStateNodeExecutor::class,
            'invoke' => InvokeNodeExecutor::class,
            'run_workflow' => RunWorkflowNodeExecutor::class,
            'tool' => ToolNodeExecutor::class,
            'skill' => SkillNodeExecutor::class,
            'rag' => RagNodeExecutor::class,
            'delay' => DelayNodeExecutor::class,
            'mcp' => McpNodeExecutor::class,
            'human' => HumanNodeExecutor::class,
            'loop' => LoopNodeExecutor::class,
            'fork' => ForkNodeExecutor::class,
            'join' => JoinNodeExecutor::class,
        ];

        // Node types whose expensive execution can be skipped on resume when the
        // node opts in via `data.checkpoint: true`.
        $checkpointable = ['agent', 'llm', 'intent_classifier', 'rag', 'tool', 'image', 'speech', 'transcribe', 'video'];
        $checkpoints = $this->app->make(CheckpointService::class);

        foreach ($types as $type => $executorClass) {
            $registry->register($type, $executorClass);

            $executor = $this->app->make($executorClass);

            if (in_array($type, $checkpointable, true)) {
                $executor = new CheckpointingExecutor($executor, $checkpoints);
            }

            $executors->register($type, $executor);
        }
    }

    protected function registerLivewireComponents(): void
    {
        Livewire::component('neuronai-studio.dashboard', Http\Livewire\Dashboard::class);
        Livewire::component('neuronai-studio.agents.index', Http\Livewire\Agents\Index::class);
        Livewire::component('neuronai-studio.agents.edit', Http\Livewire\Agents\Edit::class);
        Livewire::component('neuronai-studio.agents.playground', Http\Livewire\Agents\Playground::class);
        Livewire::component('neuronai-studio.tools.index', Http\Livewire\Tools\Index::class);
        Livewire::component('neuronai-studio.tools.edit', Http\Livewire\Tools\Edit::class);
        Livewire::component('neuronai-studio.tools.show', Http\Livewire\Tools\Show::class);
        Livewire::component('neuronai-studio.tools.registry', Http\Livewire\Tools\RegistryShow::class);
        Livewire::component('neuronai-studio.skills.index', Http\Livewire\Skills\Index::class);
        Livewire::component('neuronai-studio.skills.edit', Http\Livewire\Skills\Edit::class);
        Livewire::component('neuronai-studio.skills.show', Http\Livewire\Skills\Show::class);
        Livewire::component('neuronai-studio.plugins.index', Http\Livewire\Plugins\Index::class);
        Livewire::component('neuronai-studio.plugins.show', Http\Livewire\Plugins\Show::class);
        Livewire::component('neuronai-studio.connectors.catalog', Http\Livewire\Connectors\Catalog::class);
        Livewire::component('neuronai-studio.connectors.manage', Http\Livewire\Connectors\Manage::class);
        Livewire::component('neuronai-studio.connectors.detail', Http\Livewire\Connectors\Detail::class);
        Livewire::component('neuronai-studio.connectors.credentials', Http\Livewire\Connectors\Credentials::class);
        Livewire::component('neuronai-studio.connectors.import-mcp-json', Http\Livewire\Connectors\ImportMcpJson::class);
        Livewire::component('neuronai-studio.knowledge-bases.index', Http\Livewire\KnowledgeBases\Index::class);
        Livewire::component('neuronai-studio.knowledge-bases.edit', Http\Livewire\KnowledgeBases\Edit::class);
        Livewire::component('neuronai-studio.mcp-servers.index', Http\Livewire\McpServers\Index::class);
        Livewire::component('neuronai-studio.mcp-servers.edit', Http\Livewire\McpServers\Edit::class);
        Livewire::component('neuronai-studio.mcp-endpoints.index', Http\Livewire\McpEndpoints\Index::class);
        Livewire::component('neuronai-studio.mcp-endpoints.edit', Http\Livewire\McpEndpoints\Edit::class);
        Livewire::component('neuronai-studio.workflows.index', Http\Livewire\Workflows\Index::class);
        Livewire::component('neuronai-studio.workflows.editor', Http\Livewire\Workflows\Editor::class);
        Livewire::component('neuronai-studio.workflows.traces', Http\Livewire\Workflows\Traces::class);
        Livewire::component('neuronai-studio.workflows.trace-detail', Http\Livewire\Workflows\TraceDetail::class);
        Livewire::component('neuronai-studio.agents.evals.index', Http\Livewire\Agents\Evals\Index::class);
        Livewire::component('neuronai-studio.agents.evals.edit', Http\Livewire\Agents\Evals\Edit::class);
        Livewire::component('neuronai-studio.agents.evals.runs', Http\Livewire\Agents\Evals\Runs::class);
        Livewire::component('neuronai-studio.agents.evals.run-detail', Http\Livewire\Agents\Evals\RunDetail::class);
        Livewire::component('neuronai-studio.templates.index', Http\Livewire\Templates\Index::class);
        Livewire::component('neuronai-studio.stream-adapters.index', Http\Livewire\StreamAdapters\Index::class);
        Livewire::component('neuronai-studio.settings.variables', Http\Livewire\Settings\Variables\Index::class);
        Livewire::component('neuronai-studio.settings.variables.quick-create', Http\Livewire\Settings\Variables\QuickCreate::class);
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                InstallObservabilityCommand::class,
                ExportCommand::class,
                MakeToolCommand::class,
                EvaluationsCommand::class,
                EvalSuiteCommand::class,
                PurgeCheckpointsCommand::class,
            ]);
        }
    }

    protected function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'neuronai-studio');

        Blade::directive('neuronAIStudioStyles', function () {
            return "<?php echo '<link rel=\"stylesheet\" href=\"'.asset('vendor/neuronai-studio/css/neuronai-studio.css').'\">'; ?>";
        });
    }

    protected function registerTranslations(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'neuronai-studio');
    }
}
