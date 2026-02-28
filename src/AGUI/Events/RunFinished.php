<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class RunFinished extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::RunFinished;

    public function __construct(
        public string $threadId = '',
        public string $runId = '',
        public mixed $result = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'threadId' => $this->threadId,
            'runId' => $this->runId,
            'result' => $this->result,
        ]);
    }
}
