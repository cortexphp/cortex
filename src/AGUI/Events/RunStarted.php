<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class RunStarted extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public string $threadId = '',
        public string $runId = '',
        public ?string $parentRunId = null,
        public mixed $input = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::RunStarted;
    }
}
