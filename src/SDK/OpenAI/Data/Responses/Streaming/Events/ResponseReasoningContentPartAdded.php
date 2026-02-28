<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class ResponseReasoningContentPartAdded extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<string, mixed> $part
     */
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public int $contentIndex,
        public array $part,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            itemId: $payload['item_id'],
            outputIndex: $payload['output_index'],
            contentIndex: $payload['content_index'],
            part: $payload['part'],
        )->setRaw($payload);
    }
}
