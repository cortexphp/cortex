<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

interface CortexEvent
{
    public function eventId(): string;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
