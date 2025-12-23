<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;

final class Unknown extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public string $type,
        public array $payload,
    ) {}

    public static function from(array $payload): self
    {
        $instance = new self(
            type: $payload['type'],
            payload: $payload,
        );

        return $instance->setRaw($payload);
    }
}
