<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Cortex\Cortex;
use Cortex\LLM\Contracts\LLM;
use Cortex\Agents\AbstractAgent;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\Tools\Prebuilt\WeatherTool;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class WeatherAgent extends AbstractAgent
{
    public function name(): string
    {
        return 'weather_agent';
    }

    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string
    {
        return Cortex::prompt([
            new SystemMessage('You are a weather agent. Output in sentences.'),
            new UserMessage('What is the weather in {location}?'),
        ]);
    }

    public function llm(): ?LLM
    {
        return Cortex::llm('ollama', 'gpt-oss:20b')->ignoreFeatures();
    }

    public function tools(): array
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
