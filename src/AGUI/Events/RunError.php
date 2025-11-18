<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class RunError extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public string $message = '',
        public ?string $code = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::RunError;
    }
}
