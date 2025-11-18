<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class RunFinished extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public string $threadId = '',
        public string $runId = '',
        public mixed $result = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::RunFinished;
    }
}
