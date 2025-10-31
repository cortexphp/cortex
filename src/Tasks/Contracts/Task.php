<?php

declare(strict_types=1);

namespace Cortex\Tasks\Contracts;

use Cortex\LLM\Data\Usage;
use Cortex\Contracts\ChatMemory;
use Cortex\LLM\Contracts\LLM;
use Cortex\Contracts\Pipeable;
use Cortex\Contracts\OutputParser;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Prompts\Templates\ChatPromptTemplate;

interface Task extends Pipeable
{
    /**
     * The name of the task.
     * This is provided to the LLM to identify the task.
     */
    public function name(): string;

    /**
     * The description of the task.
     * This is provided to the LLM to describe the task.
     */
    public function description(): ?string;

    /**
     * The prompt template to use for the task.
     */
    public function prompt(): ChatPromptTemplate;

    /**
     * The LLM to use for the task.
     */
    public function llm(): LLM;

    /**
     * The output parser to use for the task.
     */
    public function outputParser(): ?OutputParser;

    /**
     * Invoke the task.
     *
     * @param array<string, mixed> $input
     */
    public function invoke(array $input = []): mixed;

    /**
     * Invoke the task and stream the output.
     *
     * @param array<string, mixed> $input
     */
    public function stream(array $input = []): ChatStreamResult;

    /**
     * Get the message memory for the task.
     */
    public function memory(): ChatMemory;

    /**
     * Get the usage for the task.
     */
    public function usage(): Usage;
}
