<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class ResponseReasoningTextDelta extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public int $contentIndex,
        public string $delta,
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
            contentIndex: $payload['content_index'],
            delta: $payload['delta'],
            sequenceNumber: $payload['sequence_number'],
        ))->setRaw($payload);
    }
}
