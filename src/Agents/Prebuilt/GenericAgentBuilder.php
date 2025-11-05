<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Override;
use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Memory\Contracts\Store;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class GenericAgentBuilder extends AbstractAgentBuilder
{
    protected static string $name = 'generic_agent';

    protected ChatPromptTemplate|ChatPromptBuilder|string $prompt;

    protected LLM|string|null $llm = null;

    /**
     * @var array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>|\Cortex\Contracts\ToolKit
     */
    protected array|ToolKit $tools = [];

    protected ToolChoice|string $toolChoice = ToolChoice::Auto;

    /**
     * @var class-string<\BackedEnum>|class-string|Cortex\JsonSchema\Types\ObjectSchema|null
     */
    protected ObjectSchema|string|null $output = null;

    protected StructuredOutputMode $outputMode = StructuredOutputMode::Auto;

    protected ?Store $memoryStore = null;

    protected int $maxSteps = 5;

    protected bool $strict = true;

    /**
     * @var array<string, mixed>
     */
    protected array $initialPromptVariables = [];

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

    public function output(): ObjectSchema|string|null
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

    public function withName(string $name): self
    {
        static::$name = $name;

        return $this;
    }

    public function withPrompt(ChatPromptTemplate|ChatPromptBuilder|string $prompt): self
    {
        $this->prompt = $prompt;

        return $this;
    }

    public function withLLM(LLM|string|null $llm): self
    {
        $this->llm = $llm;

        return $this;
    }

    public function withTools(array $tools, ToolChoice|string $toolChoice = ToolChoice::Auto): self
    {
        $this->tools = $tools;
        $this->withToolChoice($toolChoice);

        return $this;
    }

    public function withToolChoice(ToolChoice|string $toolChoice): self
    {
        $this->toolChoice = $toolChoice;

        return $this;
    }

    public function withOutput(ObjectSchema|string|null $output, StructuredOutputMode $outputMode = StructuredOutputMode::Auto): self
    {
        $this->output = $output;
        $this->withOutputMode($outputMode);

        return $this;
    }

    public function withOutputMode(StructuredOutputMode $outputMode): self
    {
        $this->outputMode = $outputMode;

        return $this;
    }

    public function withMemoryStore(Store|string|null $memoryStore): self
    {
        $this->memoryStore = $memoryStore;

        return $this;
    }

    public function withMaxSteps(int $maxSteps): self
    {
        $this->maxSteps = $maxSteps;

        return $this;
    }

    public function withStrict(bool $strict): self
    {
        $this->strict = $strict;

        return $this;
    }

    public function withInitialPromptVariables(array $initialPromptVariables): self
    {
        $this->initialPromptVariables = $initialPromptVariables;

        return $this;
    }
}
