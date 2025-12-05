<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Override;
use Cortex\Cortex;
use Cortex\Contracts\ToolKit;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\LLM;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Tools\Prebuilt\OpenMeteoWeatherTool;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class WeatherAgent extends AbstractAgentBuilder
{
    public static function name(): string
    {
        return 'weather';
    }

    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string
    {
        return Cortex::prompt([
            new SystemMessage('You are a weather agent. Output in sentences.'),
            new UserMessage('What is the weather in {location}?'),
        ]);
    }

    public function llm(): LLM|string|null
    {
        // return Cortex::llm('openai_responses', 'gpt-5-mini');//->ignoreFeatures();
        return Cortex::llm('ollama', 'gpt-oss:120b-cloud')->ignoreFeatures();
        // return Cortex::llm('openai', 'gpt-4o-mini')->ignoreFeatures();
    }

    #[Override]
    public function tools(): array|ToolKit
    {
        return [
            OpenMeteoWeatherTool::class,
        ];
    }

    public function output(): ObjectSchema|string|null
    {
        return Schema::object()->properties(
            Schema::string('location')->required(),
            Schema::string('summary')->required(),
        );
    }
}
