<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Agents\Agent;
use Cortex\Events\AgentStart;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGenerationChunk;

class TrackAgentStart implements Pipeable
{
    use CanPipe;

    public function __construct(
        protected Agent $agent,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $config->pushChunkWhenStreaming(
            new ChatGenerationChunk(
                ChunkType::RunStart,
                metadata: [
                    'run_id' => $config->runId,
                    'thread_id' => $config->threadId,
                ],
            ),
            fn() => $this->agent->dispatchEvent(new AgentStart($this->agent, $config)),
        );

        return $next($payload, $config);
    }
}
