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
     */
    public function __construct(
        public ChatGeneration $generation,
        public Usage $usage,
        public ?array $rawResponse = null,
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

    public function toArray(): array
    {
        return [
            'generation' => $this->generation,
            'usage' => $this->usage,
            'raw_response' => $this->rawResponse,
        ];
    }
}
