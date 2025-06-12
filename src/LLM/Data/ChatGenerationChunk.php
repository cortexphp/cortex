<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use DateTimeInterface;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\Messages\AssistantMessage;

readonly class ChatGenerationChunk
{
    public function __construct(
        public string $id,
        public AssistantMessage $message,
        public int $index,
        public DateTimeInterface $createdAt,
        public ?FinishReason $finishReason = null,
        public ?Usage $usage = null,
        public string $contentSoFar = '',
        public bool $isFinal = false,
        public mixed $parsedOutput = null,
        public ?string $outputParserError = null,
    ) {}

    public function cloneWithParsedOutput(mixed $parsedOutput): self
    {
        return new self(
            $this->id,
            $this->message,
            $this->index,
            $this->createdAt,
            $this->finishReason,
            $this->usage,
            $this->contentSoFar,
            $this->isFinal,
            $parsedOutput,
            $this->outputParserError,
        );
    }
}
