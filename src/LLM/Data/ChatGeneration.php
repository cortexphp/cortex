<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use DateTimeImmutable;
use DateTimeInterface;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\Messages\AssistantMessage;

readonly class ChatGeneration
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
}
