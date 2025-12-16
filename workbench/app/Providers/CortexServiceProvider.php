<?php

namespace Workbench\App\Providers;

use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\JsonSchema\Schema;
use Illuminate\Support\ServiceProvider;
use Cortex\ModelInfo\Enums\ModelFeature;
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
            llm: Cortex::llm('ollama/gpt-oss:20b')->withTemperature(1.5),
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
                    provider: 'lmstudio',
                    model: 'gpt-oss:20b',
                    parameters: [
                        'temperature' => 1.5,
                    ],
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
            name: 'generic',
            prompt: 'You are a helpful assistant.',
            llm: 'lmstudio/openai/gpt-oss-20b'
        ));

        Cortex::registerAgent(new Agent(
            name: 'code_generator',
            prompt: Cortex::prompt()->factory('blade')->make('example', [
                'name' => 'Alice',
                'language' => 'Python',
            ]),
        ));
    }
}
