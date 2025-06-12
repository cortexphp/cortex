<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

readonly class ChatResult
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
}
