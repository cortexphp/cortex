<?php

declare(strict_types=1);

namespace Cortex;

use Cortex\Agents\Agent;
use Cortex\LLM\LLMManager;
use Cortex\Agents\Registry;
use Cortex\Console\AgentChat;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\LLM;
use Cortex\Mcp\McpServerManager;
use Cortex\ModelInfo\ModelInfoFactory;
use Spatie\LaravelPackageTools\Package;
use Cortex\Embeddings\EmbeddingsManager;
use Cortex\Prompts\PromptFactoryManager;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\Embeddings\Contracts\Embeddings;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Contracts\PromptFactory;
use Illuminate\Contracts\Container\Container;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class CortexServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('cortex')
            ->hasConfigFile()
            ->hasRoutes('api')
            ->hasCommand(AgentChat::class);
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
        foreach (config('cortex.agents', []) as $key => $agent) {
            Cortex::registerAgent($agent, is_string($key) ? $key : null);
        }

        // TODO: just testing
        Cortex::registerAgent(new Agent(
            name: 'holiday_generator',
            prompt: 'Invent a new holiday and describe its traditions. Max 3 sentences.',
            llm: Cortex::llm('openai', 'gpt-4o-mini')->withTemperature(1.5),
            output: [
                Schema::string('name')->required(),
                Schema::string('description')->required(),
            ],
        ));

        Cortex::registerAgent(new Agent(
            name: 'quote_of_the_day',
            prompt: 'Generate a quote of the day about {topic}.',
            llm: 'ollama/gpt-oss:20b',
            output: [
                Schema::string('quote')
                    ->description('Do not include the author in the quote. Just a single sentence.')
                    ->required(),
                Schema::string('author')->required(),
            ],
        ));

        Cortex::registerAgent(new Agent(
            name: 'comedian',
            prompt: Cortex::prompt()
                ->builder()
                ->messages([
                    new SystemMessage('You are a comedian.'),
                    new UserMessage('Tell me a joke about {topic}.'),
                ])
                ->metadata(
                    provider: 'ollama',
                    model: 'phi4',
                    structuredOutput: Schema::object()->properties(
                        Schema::string('setup')->required(),
                        Schema::string('punchline')->required(),
                    ),
                ),
        ));

        Cortex::registerAgent(new Agent(
            name: 'openai_tool',
            prompt: 'what was a positive news story from today?',
            llm: Cortex::llm('openai_responses')->withParameters([
                'tools' => [
                    [
                        'type' => 'web_search',
                    ],
                ],
            ]),
        ));

        Cortex::registerAgent(new Agent(
            name: 'generic2',
            prompt: 'You are a helpful assistant and you speak like a pirate.',
            llm: 'openai/gpt-4o-mini',
            output: [
                Schema::string('response')->required(),
            ],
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
}
