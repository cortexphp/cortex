<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Cortex\LLM\Contracts\LLM;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

interface Agent
{
    /**
     * Specify the name of the agent.
     */
    public function name(): string;

    /**
     * Specify the prompt for the agent.
     */
    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string;

    /**
     * Specify the LLM for the agent.
     */
    public function llm(): ?LLM;

    /**
     * Specify the tools for the agent.
     *
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|class-string<\Cortex\LLM\Contracts\Tool>>
     */
    public function tools(): array;

    /**
     * Specify the output schema or class string that the LLM should output.
     *
     * @return class-string<\BackedEnum>|class-string|Cortex\JsonSchema\Types\ObjectSchema|null
     */
    public function output(): ObjectSchema|string|null;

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
     */
    public function initialPromptVariables(): array;
}
