<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\Message;

final class MessageStart extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public Message $message,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            message: Message::from($payload['message']),
        )->setRaw($payload);
    }
}
