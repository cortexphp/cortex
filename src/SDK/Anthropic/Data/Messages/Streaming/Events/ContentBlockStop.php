<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Contracts\StreamEvent;

final class ContentBlockStop extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param int $index The index of the content block in the final message.
     */
    public function __construct(
        public int $index,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            index: $payload['index'],
        )->setRaw($payload);
    }
}
