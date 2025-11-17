<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Agents\Agent;
use Cortex\Agents\Data\Step;
use Cortex\Contracts\Pipeable;
use Cortex\Events\AgentStepStart;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Support\Traits\DispatchesEvents;

class TrackAgentStepStart implements Pipeable
{
    use CanPipe;
    use DispatchesEvents;

    public function __construct(
        protected Agent $agent,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        // Only add step 1 if no steps exist yet (first invocation as a stage)
        // Subsequent invocations from HandleToolCalls will have already added the step
        if (! $config->context->hasSteps()) {
            $config->context->addStep(new Step(number: 1));
        }

        $this->dispatchEvent(new AgentStepStart($this->agent, $config));

        return $next($payload, $config);
    }

    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $this->agent->eventBelongsToThisInstance($event);
    }
}
