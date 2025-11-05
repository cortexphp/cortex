<?php

declare(strict_types=1);

namespace Cortex;

use Throwable;
use Cortex\Agents\Agent;
use Cortex\LLM\LLMManager;
use Cortex\Agents\Registry;
use Cortex\LLM\Contracts\LLM;
use Cortex\Mcp\McpServerManager;
use Cortex\JsonSchema\SchemaFactory;
use Illuminate\Support\Facades\File;
use Cortex\ModelInfo\ModelInfoFactory;
use Cortex\Agents\AbstractAgentBuilder;
use Spatie\LaravelPackageTools\Package;
use Cortex\Agents\Prebuilt\WeatherAgent;
use Cortex\Embeddings\EmbeddingsManager;
use Cortex\Prompts\PromptFactoryManager;
use Cortex\Embeddings\Contracts\Embeddings;
use Cortex\Prompts\Contracts\PromptFactory;
use Illuminate\Contracts\Container\Container;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class CortexServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('cortex')
            ->hasConfigFile()
            ->hasRoutes('api');
    }

    public function packageRegistered(): void
    {
        $this->registerLLMManager();
        $this->registerEmbeddingsManager();
        $this->registerMcpServerManager();
        $this->registerPromptFactoryManager();
        $this->registerModelInfoFactory();
        $this->registerAgentRegistry();
    }

    public function packageBooted(): void
    {
        // $this->discoverAgents();

        // TODO: just testing
        Cortex::registerAgent('weather', WeatherAgent::class);
        Cortex::registerAgent('holiday_generator', new Agent(
            name: 'holiday_generator',
            prompt: 'Invent a new holiday and describe its traditions. Max 2 paragraphs.',
            llm: Cortex::llm('ollama', 'mistral-small3.1')->ignoreFeatures()->withTemperature(2.0),
            output: SchemaFactory::object()->properties(
                SchemaFactory::string('name')->required(),
                SchemaFactory::string('description')->required(),
            ),
        ));
    }

    protected function registerLLMManager(): void
    {
        $this->app->singleton('cortex.llm', fn(Container $app): LLMManager => new LLMManager($app));
        $this->app->alias('cortex.llm', LLMManager::class);
        $this->app->bind(LLM::class, fn(Container $app) => $app->make('cortex.llm')->driver());
    }

    protected function registerEmbeddingsManager(): void
    {
        $this->app->singleton('cortex.embeddings', fn(Container $app): EmbeddingsManager => new EmbeddingsManager($app));
        $this->app->alias('cortex.embeddings', EmbeddingsManager::class);
        $this->app->bind(Embeddings::class, fn(Container $app) => $app->make('cortex.embeddings')->driver());
    }

    protected function registerMcpServerManager(): void
    {
        $this->app->singleton('cortex.mcp_server', fn(Container $app): McpServerManager => new McpServerManager($app));
        $this->app->alias('cortex.mcp_server', McpServerManager::class);
    }

    protected function registerPromptFactoryManager(): void
    {
        $this->app->singleton('cortex.prompt_factory', fn(Container $app): PromptFactoryManager => new PromptFactoryManager($app));
        $this->app->alias('cortex.prompt_factory', PromptFactoryManager::class);
        $this->app->bind(PromptFactory::class, fn(Container $app) => $app->make('cortex.prompt_factory')->driver());
    }

    protected function registerModelInfoFactory(): void
    {
        $this->app->singleton('cortex.model_info_factory', function (Container $app): ModelInfoFactory {
            $providers = [];
            foreach ($app->make('config')->get('cortex.model_info.providers', []) as $provider => $config) {
                // $app->when($provider)
                //     ->needs(CacheInterface::class)
                //     ->give($app->make('cache')->store());

                $providers[] = $app->make($provider, is_array($config) ? $config : []);
            }

            return new ModelInfoFactory(
                $providers,
                $app->make('cache')->store(),
            );
        });

        $this->app->alias('cortex.model_info_factory', ModelInfoFactory::class);
    }

    protected function registerAgentRegistry(): void
    {
        $this->app->singleton('cortex.agent_registry', fn(Container $app): Registry => new Registry());
        $this->app->alias('cortex.agent_registry', Registry::class);
    }

    /**
     * Discover and register agents from the configured directory.
     */
    protected function discoverAgents(): void
    {
        $config = $this->app->make('config');

        if (! $config->get('cortex.agents.auto_discover', true)) {
            return;
        }

        $path = $config->get('cortex.agents.path');

        if ($path === null) {
            $path = app_path('Agents');
        }

        if (! is_dir($path)) {
            return;
        }

        /** @var Registry $registry */
        $registry = $this->app->make('cortex.agents');

        // Use Laravel's File facade to get all PHP files recursively
        $files = File::allFiles($path);

        foreach ($files as $file) {
            // Convert file path to class name using PSR-4 autoloading
            $className = $this->getClassNameFromPath($file->getPathname(), $path);

            if ($className === null) {
                continue;
            }

            // Check if class exists (Composer autoloader will load it)
            if (! class_exists($className)) {
                continue;
            }

            if (! is_subclass_of($className, AbstractAgentBuilder::class)) {
                continue;
            }

            try {
                // Register the agent
                $registry->register($className::make()->name(), $className);
            } catch (Throwable) {
                // Skip agents that can't be instantiated
                continue;
            }
        }
    }

    /**
     * Convert file path to fully qualified class name.
     * Assumes PSR-4 autoloading structure.
     */
    protected function getClassNameFromPath(string $filePath, string $basePath): ?string
    {
        // Get relative path from base path
        $relativePath = str_replace($basePath, '', $filePath);
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');

        // Remove .php extension
        str_replace('.php', '', $relativePath);

        // Extract namespace from file content
        $content = file_get_contents($filePath);

        if ($content === false) {
            return null;
        }

        // Extract namespace
        if (in_array(preg_match('/namespace\s+([^;]+);/', $content, $matches), [0, false], true)) {
            return null;
        }

        $namespace = trim($matches[1]);

        // Extract class name
        if (in_array(preg_match('/class\s+(\w+)/', $content, $matches), [0, false], true)) {
            return null;
        }

        $className = $matches[1];

        return $namespace . '\\' . $className;
    }
}
