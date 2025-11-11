<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeContext;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\ToolMessage;

interface Tool
{
    /**
     * Get the name of the tool.
     */
    public function name(): string;

    /**
     * Get the description of the tool.
     */
    public function description(): string;

    /**
     * Get the schema of the tool.
     */
    public function schema(): ObjectSchema;

    /**
     * Get the formatted output of the tool.
     *
     * @return array<string, mixed>
     */
    public function format(): array;

    /**
     * Invoke the tool.
     *
     * @param ToolCall|array<int, mixed> $arguments
     */
    public function invoke(ToolCall|array $arguments = [], ?RuntimeContext $context = null): mixed;

    /**
     * Invoke the tool as a tool message.
     */
    public function invokeAsToolMessage(ToolCall $toolCall, ?RuntimeContext $context = null): ToolMessage;
}
