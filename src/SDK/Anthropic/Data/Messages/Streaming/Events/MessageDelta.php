<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Data\Messages\Usage;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;

final class MessageDelta extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public string $stopReason,
        public Usage $cumulativeUsage,
        public ?string $stopSequence = null,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            stopReason: $payload['delta']['stop_reason'],
            cumulativeUsage: Usage::from($payload['usage']),
            stopSequence: $payload['delta']['stop_sequence'] ?? null,
        )->setRaw($payload);
    }
}
