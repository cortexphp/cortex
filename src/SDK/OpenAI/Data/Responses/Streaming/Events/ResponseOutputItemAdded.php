<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\OutputItem;
use Cortex\SDK\OpenAI\Contracts\StreamEvent;
use Cortex\SDK\OpenAI\Data\Responses\Response;

final class ResponseOutputItemAdded extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public int $outputIndex,
        public OutputItem $item,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            outputIndex: $payload['output_index'],
            item: Response::mapOutputItem($payload['item']),
        )->setRaw($payload);
    }
}
