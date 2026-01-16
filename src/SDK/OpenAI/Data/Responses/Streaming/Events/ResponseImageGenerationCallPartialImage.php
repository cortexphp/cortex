<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class ResponseImageGenerationCallPartialImage extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public string $partialImageB64,
        public int $partialImageIndex,
        public int $sequenceNumber,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return (new self(
            itemId: $payload['item_id'],
            outputIndex: $payload['output_index'],
            partialImageB64: $payload['partial_image_b64'],
            partialImageIndex: $payload['partial_image_index'],
            sequenceNumber: $payload['sequence_number'],
        ))->setRaw($payload);
    }
}
