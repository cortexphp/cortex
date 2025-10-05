<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use DateTimeInterface;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\Messages\AssistantMessage;

readonly class ChatGenerationChunk
{
    public ?ChunkType $type;

    public function __construct(
        public string $id,
        public AssistantMessage $message,
        public int $index,
        public DateTimeInterface $createdAt,
        ?ChunkType $type = null,
        public ?FinishReason $finishReason = null,
        public ?Usage $usage = null,
        public string $contentSoFar = '',
        public bool $isFinal = false,
        public mixed $parsedOutput = null,
        public ?string $outputParserError = null,
    ) {
        $this->type = $type ?? $this->resolveType();
    }

    /**
     * Fallback method to resolve chunk type when not explicitly provided by the LLM driver.
     * This is a best-effort inference and may not be as accurate as driver-specific logic.
     * Prefer having the LLM driver provide the chunk type explicitly when possible.
     */
    private function resolveType(): ChunkType
    {
        // Final chunks: Use finish reason to determine completion type
        if ($this->finishReason !== null) {
            return match ($this->finishReason) {
                FinishReason::ToolCalls => ChunkType::ToolInputEnd,
                default => ChunkType::Done,
            };
        }

        // First chunk: Assistant message with no accumulated content
        if ($this->message->role() === MessageRole::Assistant && $this->contentSoFar === '') {
            return ChunkType::MessageStart;
        }

        // Tool-related chunks: Has tool calls
        if ($this->message->toolCalls?->isNotEmpty()) {
            return ChunkType::ToolInputDelta;
        }

        // Default: Treat as text delta
        return ChunkType::TextDelta;
    }

    public function cloneWithParsedOutput(mixed $parsedOutput): self
    {
        return new self(
            $this->id,
            $this->message,
            $this->index,
            $this->createdAt,
            $this->type,
            $this->finishReason,
            $this->usage,
            $this->contentSoFar,
            $this->isFinal,
            $parsedOutput,
            $this->outputParserError,
        );
    }
}
