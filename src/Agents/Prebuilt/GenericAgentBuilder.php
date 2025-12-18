<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Override;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Agents\Concerns\SetsAgentProperties;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class GenericAgentBuilder extends AbstractAgentBuilder
{
    use SetsAgentProperties;

    protected static string $name = 'generic_agent';

    public static function name(): string
    {
        return static::$name;
    }

    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string
    {
        return $this->prompt ?? 'You are a helpful assistant.';
    }

    public function llm(): LLM|string|null
    {
        return $this->llm;
    }

    #[Override]
    public function tools(): array
    {
        return $this->tools;
    }

    #[Override]
    public function toolChoice(): ToolChoice
    {
        return $this->toolChoice;
    }

    public function output(): ObjectSchema|array|string|null
    {
        return $this->output;
    }

    #[Override]
    public function outputMode(): StructuredOutputMode
    {
        return $this->outputMode;
    }

    #[Override]
    public function maxSteps(): int
    {
        return $this->maxSteps;
    }

    #[Override]
    public function strict(): bool
    {
        return $this->strict;
    }

    #[Override]
    public function initialPromptVariables(): array
    {
        return $this->initialPromptVariables;
    }

    #[Override]
    public function middleware(): array
    {
        return $this->middleware;
    }

    public function withName(string $name): self
    {
        static::$name = $name;

        return $this;
    }
}
