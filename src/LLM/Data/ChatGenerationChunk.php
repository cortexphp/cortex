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

    private function resolveType(): ChunkType
    {
        if ($this->message->role() === MessageRole::Assistant && $this->contentSoFar === '') {
            return ChunkType::MessageStart;
        }

        return ChunkType::Done;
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
