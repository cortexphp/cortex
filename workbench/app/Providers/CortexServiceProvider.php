<?php

namespace Workbench\App\Providers;

use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\JsonSchema\Schema;
use Illuminate\Support\ServiceProvider;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;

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
            name: 'generic',
            prompt: 'You are a helpful assistant.',
            // llm: 'ollama/gpt-oss:20b',
            llm: 'lmstudio/openai/gpt-oss-20b'
        ));
    }
}
