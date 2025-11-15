<?php

declare(strict_types=1);

namespace Cortex\Agents\Data;

use Cortex\LLM\Data\Usage;
use Cortex\LLM\Data\ToolCallCollection;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
class Step implements Arrayable
{
    public function __construct(
        public int $number,
        public ToolCallCollection $toolCalls = new ToolCallCollection(),
        public ?Usage $usage = null,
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

    public function setToolCalls(ToolCallCollection $toolCalls): self
    {
        $this->toolCalls = $toolCalls;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'has_tool_calls' => $this->hasToolCalls(),
            'tool_calls' => $this->toolCalls->toArray(),
            'usage' => $this->usage?->toArray(),
        ];
    }
}
