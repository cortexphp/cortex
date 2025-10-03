<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use DateTimeImmutable;
use DateTimeInterface;
use Cortex\LLM\Enums\FinishReason;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\LLM\Data\Messages\AssistantMessage;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ChatGeneration implements Arrayable
{
    public function __construct(
        public AssistantMessage $message,
        public int $index,
        public DateTimeInterface $createdAt,
        public FinishReason $finishReason,
        public mixed $parsedOutput = null,
        public ?string $outputParserError = null,
    ) {}

    public function cloneWithMessage(AssistantMessage $message): self
    {
        return new self(
            $message,
            $this->index,
            $this->createdAt,
            $this->finishReason,
            $this->parsedOutput,
            $this->outputParserError,
        );
    }

    public function cloneWithParsedOutput(mixed $parsedOutput): self
    {
        return new self(
            $this->message,
            $this->index,
            $this->createdAt,
            $this->finishReason,
            $parsedOutput,
            $this->outputParserError,
        );
    }

    public static function fromMessage(AssistantMessage $message, ?FinishReason $finishReason = null): self
    {
        // TODO: move to FakeChatGeneration
        return new self(
            message: $message,
            index: 0,
            createdAt: new DateTimeImmutable(),
            finishReason: $finishReason ?? FinishReason::Stop,
        );
    }

    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'created_at' => $this->createdAt,
            'finish_reason' => $this->finishReason->value,
            'parsed_output' => $this->parsedOutput,
            'output_parser_error' => $this->outputParserError,
            'message' => $this->message,
        ];
    }
}
