<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\Message;

final class MessageStart extends AbstractStreamEvent implements StreamEvent
{
    public string $type = 'message_start';

    public function __construct(
        public Message $message,
    ) {}

    public static function from(array $payload): self
    {
        $instance = new self(
            message: Message::from($payload['message']),
        );

        return $instance->setRaw($payload);
    }
}
