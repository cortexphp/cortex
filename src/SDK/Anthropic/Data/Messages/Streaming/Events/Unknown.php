<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;

final class Unknown extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $type,
        public array $payload,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            type: $payload['type'],
            payload: $payload,
        )->setRaw($payload);
    }
}
