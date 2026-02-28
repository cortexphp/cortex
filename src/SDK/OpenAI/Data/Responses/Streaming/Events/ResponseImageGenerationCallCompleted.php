<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class ResponseImageGenerationCallCompleted extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<int|string, mixed> $images
     */
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public array $images,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            itemId: $payload['item_id'],
            outputIndex: $payload['output_index'],
            images: $payload['images'] ?? [],
        )->setRaw($payload);
    }
}
