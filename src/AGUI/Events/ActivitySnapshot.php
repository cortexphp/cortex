<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class ActivitySnapshot extends AbstractEvent
{
    /**
     * @param array<array-key, mixed> $content
     */
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public string $messageId = '',
        public string $activityType = '',
        public array $content = [],
        public bool $replace = true,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::ActivitySnapshot;
    }
}
