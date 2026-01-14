<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Cortex\Agents\Agent;
use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

interface AgentBuilder
{
    /**
     * Specify the id of the agent.
     */
    public static function id(): string;

    /**
     * Specify the name of the agent.
     */
    public function name(): ?string;

    /**
     * Specify the description of the agent.
     */
    public function description(): ?string;

    /**
     * Specify the prompt for the agent.
     */
    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string;

    /**
     * Specify the LLM for the agent.
     */
    public function llm(): LLM|string|null;

    /**
     * Specify the tools for the agent.
     *
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|class-string<\Cortex\LLM\Contracts\Tool>>|\Cortex\Contracts\ToolKit
     */
    public function tools(): array|ToolKit;

    /**
     * Specify the tool choice for the agent.
     */
    public function toolChoice(): ToolChoice|string;

    /**
     * Specify the output schema or class string that the LLM should output.
     *
     * @return class-string<\BackedEnum>|class-string|\Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\JsonSchema>|null
     */
    public function output(): ObjectSchema|array|string|null;

    /**
     * Specify the structured output mode for the agent.
     */
    public function outputMode(): StructuredOutputMode;

    /**
     * Specify the maximum number of steps the agent should take.
     */
    public function maxSteps(): int;

    /**
     * Specify whether the agent should be strict about the input and output.
     */
    public function strict(): bool;

    /**
     * Specify the initial prompt variables.
     *
     * @return array<string, mixed>
     */
    public function initialPromptVariables(): array;

    /**
     * Specify the middleware for the agent.
     *
     * @return array<int, BeforePromptMiddleware|BeforeModelMiddleware|AfterModelMiddleware>
     */
    public function middleware(): array;

    /**
     * Build the agent instance using the methods defined in this class.
     */
    public function build(): Agent;
}
