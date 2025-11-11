<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Override;
use Cortex\Cortex;
use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\Tools\Prebuilt\WeatherTool;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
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
        ])->strict(false);
    }

    public function llm(): LLM|string|null
    {
        return Cortex::llm('ollama', 'gpt-oss:20b')->ignoreFeatures();
    }

    #[Override]
    public function tools(): array|ToolKit
    {
        return [
            WeatherTool::class,
        ];
    }

    public function output(): ObjectSchema|string|null
    {
        return SchemaFactory::object()->properties(
            SchemaFactory::string('location')->required(),
            SchemaFactory::string('summary')->required(),
        );
    }
}
