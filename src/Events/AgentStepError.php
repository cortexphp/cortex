<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Agents\Agent;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\AgentEvent;

readonly class AgentStepError implements AgentEvent
{
    public function __construct(
        public Agent $agent,
        public Throwable $exception,
        public ?RuntimeConfig $config = null,
    ) {}

    public function eventId(): string
    {
        return 'agent.step_error';
    }

    public function toArray(): array
    {
        return [
            'run_id' => $this->config?->runId,
            'thread_id' => $this->config?->threadId,
            'agent' => $this->agent->getId(),
            'error' => $this->exception->getMessage(),
        ];
    }
}
