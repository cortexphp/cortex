<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ChatResult implements Arrayable
{
    public ChatGeneration $generation;

    public mixed $parsedOutput;

    /**
     * @param array<int, ChatGeneration> $generations
     * @param array<int, mixed> $rawResponse
     */
    public function __construct(
        public array $generations,
        public Usage $usage,
        public array $rawResponse = [],
    ) {
        $this->generation = $generations[0];
        $this->parsedOutput = $generations[0]->parsedOutput;
    }

    public function toArray(): array
    {
        return [
            'generation' => $this->generation,
            'usage' => $this->usage,
        ];
    }
}
