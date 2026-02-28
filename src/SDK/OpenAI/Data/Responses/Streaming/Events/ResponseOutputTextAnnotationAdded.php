<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class ResponseOutputTextAnnotationAdded extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<string, mixed> $annotation
     */
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public int $contentIndex,
        public int $annotationIndex,
        public array $annotation,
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
            annotationIndex: $payload['annotation_index'],
            annotation: $payload['annotation'],
        )->setRaw($payload);
    }
}
