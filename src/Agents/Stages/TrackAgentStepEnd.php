<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Agents\Agent;
use Cortex\Contracts\Pipeable;
use Cortex\Events\AgentStepEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;

class TrackAgentStepEnd implements Pipeable
{
    use CanPipe;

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

        // Only push StepEnd chunk and dispatch event when it's the final chunk or a non-streaming result
        if ($generation !== null) {
            if ($config->streaming) {
                dump('pushing step end chunk');
                $config->stream->push(new ChatGenerationChunk(ChunkType::StepEnd));
            } else {
                $this->agent->dispatchEvent(new AgentStepEnd($this->agent, $config));
            }
        }

        return $next($payload, $config);
    }
}
