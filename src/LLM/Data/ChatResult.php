<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ChatResult implements Arrayable
{
    public mixed $parsedOutput;

    /**
     * @param array<int, mixed>|null $rawResponse
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public ChatGeneration $generation,
        public Usage $usage,
        public ?array $rawResponse = null,
        public array $metadata = [],
    ) {
        $this->parsedOutput = $this->generation->parsedOutput;
    }

    public function cloneWithGeneration(ChatGeneration $generation): self
    {
        return new self(
            $generation,
            $this->usage,
            $this->rawResponse,
        );
    }

    public function content(): mixed
    {
        return $this->generation->parsedOutput
            ?? $this->generation->message->content();
    }

    public function text(): ?string
    {
        return $this->generation->message->text();
    }

    public function toArray(): array
    {
        return [
            'generation' => $this->generation,
            'usage' => $this->usage,
            'raw_response' => $this->rawResponse,
            'metadata' => $this->metadata,
        ];
    }
}
