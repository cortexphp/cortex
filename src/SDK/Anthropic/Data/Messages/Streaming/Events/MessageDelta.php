<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Data\Messages\Usage;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;

final class MessageDelta extends AbstractStreamEvent implements StreamEvent
{
    public string $type = 'message_delta';

    public function __construct(
        public string $stopReason,
        public Usage $cumulativeUsage,
        public ?string $stopSequence = null,
    ) {}

    public static function from(array $payload): self
    {
        $instance = new self(
            stopReason: $payload['delta']['stop_reason'],
            cumulativeUsage: Usage::from($payload['usage']),
            stopSequence: $payload['delta']['stop_sequence'] ?? null,
        );

        return $instance->setRaw($payload);
    }
}
