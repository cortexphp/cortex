<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use InvalidArgumentException;
use Cortex\SDK\OpenAI\Contracts\StreamEvent;
use Cortex\SDK\OpenAI\Data\Responses\Response;
use Cortex\SDK\OpenAI\Data\Responses\Message\OutputText;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\MessageOutputItem;

final class ResponseContentPartAdded extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public int $contentIndex,
        public object $part,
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
            part: self::mapPart($payload['part']),
        ))->setRaw($payload);
    }

    protected static function mapPart(array $part): object
    {
        return MessageOutputItem::mapContent($part);
    }
}
