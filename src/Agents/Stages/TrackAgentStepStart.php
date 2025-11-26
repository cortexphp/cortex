<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Agents\Agent;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\AgentStepStart;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGenerationChunk;

class TrackAgentStepStart implements Pipeable
{
    use CanPipe;

    public function __construct(
        protected Agent $agent,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        // Only add step 1 if no steps exist yet (first invocation as a stage)
        // Subsequent invocations from HandleToolCalls will have already added the step
        if (! $config->context->hasSteps()) {
            $config->context->addInitialStep();
        }

        if ($config->streaming) {
            $config->stream->push(new ChatGenerationChunk(ChunkType::StepStart));
        } else {
            $this->agent->dispatchEvent(new AgentStepStart($this->agent, $config));
        }

        return $next($payload, $config);
    }
}
