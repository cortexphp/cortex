<?php

namespace Workbench\App\Providers;

use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\JsonSchema\Schema;
use function Cortex\Support\tool;
use Cortex\Memory\Stores\CacheStore;
use Illuminate\Support\ServiceProvider;

use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use function Orchestra\Testbench\package_path;

class CortexServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        config()->set(
            'cortex.prompt_factory.blade.path',
            package_path('workbench/resources/views/prompts'),
        );

        Cortex::registerAgent(new Agent(
            name: 'holiday_generator',
            prompt: 'Invent a new holiday and describe its traditions. Max 3 sentences.',
            llm: Cortex::llm('lmstudio/openai/gpt-oss-20b')->withTemperature(1.5),
            output: [
                Schema::string('name')->required(),
                Schema::string('description')->required(),
            ],
        ));

        Cortex::registerAgent(new Agent(
            name: 'quote_of_the_day',
            prompt: 'Generate a quote of the day about {topic}.',
            llm: 'lmstudio/openai/gpt-oss-20b',
            output: [
                Schema::string('quote')
                    ->description('Do not include the author in the quote. Just a single sentence.')
                    ->required(),
                Schema::string('author')
                    ->required(),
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
                    provider: 'anthropic',
                    model: 'claude-haiku-4-5',
                    parameters: [
                        'max_tokens' => 100,
                    ],
                    structuredOutput: Schema::object()->properties(
                        Schema::string('setup')->required(),
                        Schema::string('punchline')->required(),
                    ),
                ),
        ));

        Cortex::registerAgent(new Agent(
            name: 'generic',
            prompt: 'You are a helpful assistant.',
            llm: 'lmstudio/openai/gpt-oss-20b',
            memoryStore: new CacheStore(cache: cache()->store('file'), threadId: 'generic'),
        ));

        Cortex::registerAgent(new Agent(
            name: 'generic_thinking',
            prompt: 'You are a helpful assistant.',
            llm: Cortex::llm('anthropic/claude-3-7-sonnet-20250219')
                ->withMaxTokens(2048)
                ->withParameters([
                    'thinking' => [
                        'type' => 'enabled',
                        'budget_tokens' => 1024,
                    ],
                ])
        ));

        Cortex::registerAgent(new Agent(
            name: 'generic_anthropic',
            prompt: 'You are a helpful assistant.',
            llm: 'anthropic/claude-3-7-sonnet-20250219'
        ));

        Cortex::registerAgent(new Agent(
            name: 'function_gemma',
            llm: 'lmstudio/functiongemma-270m-it',
            prompt: 'You are a helpful assistant.',
            tools: [
                tool(
                    'toggle_light',
                    'Toggle the light in the room',
                    fn(bool $onOrOff): string => 'Light toggled ' . ($onOrOff ? 'on' : 'off') . '.',
                ),
            ],
        ));

        Cortex::registerAgent(new Agent(
            name: 'code_generator',
            prompt: Cortex::prompt()->factory('blade')->make('example'),
        ));
    }
}
