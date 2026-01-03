<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\Message;
use Cortex\SDK\Anthropic\Contracts\ContentBlock;

final class ContentBlockStart extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param int $index The index of the content block in the final message.
     */
    public function __construct(
        public int $index,
        public ContentBlock $contentBlock,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            index: $payload['index'],
            contentBlock: Message::mapContentBlock($payload['content_block']),
        )->setRaw($payload);
    }
}
