<?php

declare(strict_types=1);

namespace Cortex\Embeddings\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class Document implements Arrayable
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public string $content,
        public array $metadata = [],
    ) {}

    /**
     * @return array{content: string, metadata: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'metadata' => $this->metadata,
        ];
    }
}
