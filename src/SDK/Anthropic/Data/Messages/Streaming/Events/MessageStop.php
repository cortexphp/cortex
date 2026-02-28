<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;

final class MessageStop extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self()->setRaw($payload);
    }
}
