<?php

declare(strict_types=1);

namespace Cortex\Agents\Concerns;

use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Memory\Contracts\Store;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Agents\Contracts\AfterModelMiddleware;
use Cortex\Agents\Contracts\BeforeModelMiddleware;
use Cortex\Agents\Contracts\BeforePromptMiddleware;

trait SetsAgentProperties
{
    protected ChatPromptTemplate|ChatPromptBuilder|string $prompt;

    protected LLM|string|null $llm = null;

    /**
     * @var array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>|\Cortex\Contracts\ToolKit
     */
    protected array|ToolKit $tools = [];

    protected ToolChoice|string $toolChoice = ToolChoice::Auto;

    /**
     * @var class-string|\Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\JsonSchema>|null
     */
    protected ObjectSchema|array|string|null $output = null;

    protected StructuredOutputMode $outputMode = StructuredOutputMode::Auto;

    protected ?Store $memoryStore = null;

    protected int $maxSteps = 5;

    protected bool $strict = true;

    /**
     * @var array<string, mixed>
     */
    protected array $initialPromptVariables = [];

    /**
     * @var array<int, BeforePromptMiddleware|BeforeModelMiddleware|AfterModelMiddleware>
     */
    protected array $middleware = [];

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

    /**
     * @param array<array-key, \Cortex\LLM\Contracts\Tool|\Closure|string>|\Cortex\Contracts\ToolKit $tools
     */
    public function withTools(array|ToolKit $tools, ToolChoice|string|null $toolChoice = null): self
    {
        $this->tools = $tools;

        if ($toolChoice !== null) {
            $this->withToolChoice($toolChoice);
        }

        return $this;
    }

    public function withToolChoice(ToolChoice|string $toolChoice): self
    {
        $this->toolChoice = $toolChoice;

        return $this;
    }

    /**
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\JsonSchema>|null $output
     */
    public function withOutput(ObjectSchema|array|string|null $output, ?StructuredOutputMode $outputMode = null): self
    {
        $this->output = $output;

        if ($outputMode !== null) {
            $this->withOutputMode($outputMode);
        }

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

    /**
     * @param array<string, mixed> $initialPromptVariables
     */
    public function withInitialPromptVariables(array $initialPromptVariables): self
    {
        $this->initialPromptVariables = $initialPromptVariables;

        return $this;
    }

    /**
     * @param array<int, BeforePromptMiddleware|BeforeModelMiddleware|AfterModelMiddleware> $middleware
     */
    public function withMiddleware(array $middleware): self
    {
        $this->middleware = $middleware;

        return $this;
    }
}
