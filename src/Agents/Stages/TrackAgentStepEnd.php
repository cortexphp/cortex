<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Agents\Agent;
use Cortex\Contracts\Pipeable;
use Cortex\Events\AgentStepEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Support\Traits\DispatchesEvents;

class TrackAgentStepEnd implements Pipeable
{
    use CanPipe;
    use DispatchesEvents;

    public function __construct(
        protected Agent $agent,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        // Extract generation from payload to check for tool calls
        $generation = match (true) {
            $payload instanceof ChatGeneration => $payload,
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload,
            $payload instanceof ChatResult => $payload->generation,
            default => null,
        };

        // Set tool calls on the current step if the generation has them
        if ($generation !== null && $generation->message->hasToolCalls()) {
            $config->context->getCurrentStep()->setToolCalls($generation->message->toolCalls);
        }

        $this->dispatchEvent(new AgentStepEnd($this->agent, $config));

        return $next($payload, $config);
    }

    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $this->agent->eventBelongsToThisInstance($event);
    }
}
