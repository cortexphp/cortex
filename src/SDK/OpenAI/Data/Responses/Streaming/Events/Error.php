<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class Error extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<string, mixed> $error
     */
    public function __construct(
        public array $error,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            error: $payload['error'],
        )->setRaw($payload);
    }
}
