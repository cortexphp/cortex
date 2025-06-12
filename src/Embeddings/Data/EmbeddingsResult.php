<?php

declare(strict_types=1);

namespace Cortex\Embeddings\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class EmbeddingsResult implements Arrayable
{
    /**
     * @param array<int, array<int, float>> $embeddings
     */
    public function __construct(
        public array $embeddings,
        public int $size,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'embeddings' => $this->embeddings,
            'size' => $this->size,
        ];
    }
}
