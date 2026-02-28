<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class FunctionCall implements Arrayable
{
    /**
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments,
        public ?string $delta = null,
    ) {}

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'arguments' => $this->arguments,
            'delta' => $this->delta,
        ];
    }
}
