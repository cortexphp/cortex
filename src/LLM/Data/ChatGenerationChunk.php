<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Throwable;
use DateTimeImmutable;
use DateTimeInterface;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Contracts\Content;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\Messages\ToolMessage;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ChatGenerationChunk implements Arrayable
{
    /**
     * @param array<\Cortex\LLM\Contracts\Content> $contentSoFar
     * @param array<string, mixed>|null $rawChunk
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public ChunkType $type,
        public ?string $id = null,
        public AssistantMessage|ToolMessage $message = new AssistantMessage(),
        public DateTimeInterface $createdAt = new DateTimeImmutable(),
        public ?FinishReason $finishReason = null,
        public ?Usage $usage = null,
        public array $contentSoFar = [],
        public bool $isFinal = false,
        public mixed $parsedOutput = null,
        public ?string $outputParserError = null,
        public ?array $rawChunk = null,
        public ?Throwable $exception = null,
        public array $metadata = [],
    ) {}

    public function content(): mixed
    {
        return $this->parsedOutput ?? $this->message->content();
    }

    public function text(): ?string
    {
        return $this->message->text();
    }

    public function reasoning(): ?string
    {
        return $this->message->reasoning();
    }

    public function isTextEmpty(): bool
    {
        return $this->message->isTextEmpty();
    }

    public function isReasoningEmpty(): bool
    {
        return $this->message->isReasoningEmpty();
    }

    public function isToolInputEmpty(): bool
    {
        return $this->message->isToolInputEmpty();
    }

    /**
     * Get the text content that has been streamed so far.
     */
    public function textSoFar(): ?string
    {
        /** @var \Cortex\LLM\Data\Messages\Content\TextContent|null $textContent */
        $textContent = collect($this->contentSoFar)
            ->first(fn(Content $content): bool => $content instanceof TextContent);

        return $textContent?->text;
    }

    /**
     * Get the reasoning content that has been streamed so far.
     */
    public function reasoningSoFar(): ?string
    {
        /** @var \Cortex\LLM\Data\Messages\Content\ReasoningContent|null $reasoningContent */
        $reasoningContent = collect($this->contentSoFar)
            ->first(fn(Content $content): bool => $content instanceof ReasoningContent);

        return $reasoningContent?->reasoning;
    }

    public function cloneWithParsedOutput(mixed $parsedOutput): self
    {
        return new self(
            $this->type,
            $this->id,
            $this->message,
            $this->createdAt,
            $this->finishReason,
            $this->usage,
            $this->contentSoFar,
            $this->isFinal,
            $parsedOutput,
            $this->outputParserError,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'message' => $this->message->toArray(),
            'finish_reason' => $this->finishReason?->value,
            'usage' => $this->usage?->toArray(),
            'content_so_far' => $this->contentSoFar,
            'is_final' => $this->isFinal,
            'parsed_output' => $this->parsedOutput,
            'output_parser_error' => $this->outputParserError,
            'created_at' => $this->createdAt,
            'raw_chunk' => $this->rawChunk,
            'exception' => $this->exception?->getMessage(),
            'metadata' => $this->metadata,
        ];
    }
}
