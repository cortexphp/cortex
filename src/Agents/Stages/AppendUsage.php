<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\LLM\Data\Usage;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Support\Traits\CanPipe;
use Cortex\Pipeline\RuntimeContext;
use Cortex\LLM\Data\ChatGenerationChunk;

class AppendUsage implements Pipeable
{
    use CanPipe;

    public function __construct(
        protected Usage $usage,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
    {
        $usage = match (true) {
            $payload instanceof ChatResult, $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload->usage,
            default => null,
        };

        if ($usage !== null) {
            $this->usage->add($usage);
        }

        return $next($payload, $context);
    }
}
