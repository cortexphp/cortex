<?php

declare(strict_types=1);

namespace Cortex\Agents\Data;

use Cortex\LLM\Data\Usage;
use Cortex\LLM\Data\ToolCallCollection;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\LLM\Data\Messages\AssistantMessage;

/**
 * @implements Arrayable<string, mixed>
 */
class Step implements Arrayable
{
    public function __construct(
        public int $number,
        public ?AssistantMessage $message = null,
        public ToolCallCollection $toolCalls = new ToolCallCollection(),
        public ?Usage $usage = null,
        public mixed $parsedOutput = null,
    ) {}

    public function hasToolCalls(): bool
    {
        return $this->toolCalls->isNotEmpty();
    }

    public function setUsage(Usage $usage): self
    {
        $this->usage = $usage;

        return $this;
    }

    public function setAssistantMessage(AssistantMessage $message): self
    {
        $this->message = $message;

        if ($message->hasToolCalls()) {
            $this->toolCalls = $message->toolCalls;
        }

        return $this;
    }

    public function setParsedOutput(mixed $parsedOutput): self
    {
        $this->parsedOutput = $parsedOutput;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'message' => $this->message?->toArray(),
            'has_tool_calls' => $this->hasToolCalls(),
            'parsed_output' => $this->parsedOutput,
            'usage' => $this->usage?->toArray(),
        ];
    }
}
