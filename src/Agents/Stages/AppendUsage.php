<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\LLM\Data\Usage;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGenerationChunk;

class AppendUsage implements Pipeable
{
    use CanPipe;

    public function __construct(
        protected Usage $usage,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $usage = match (true) {
            $payload instanceof ChatResult, $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload->usage,
            default => null,
        };

        if ($usage !== null) {
            $this->usage->add($usage);
            $config->context->getCurrentStep()->setUsage($this->usage);
            // $config->context->set('usage', $this->usage->toArray());
            // $config->context->set('usage_total', $this->usage->add($usage)->toArray());
        }

        return $next($payload, $config);
    }
}
