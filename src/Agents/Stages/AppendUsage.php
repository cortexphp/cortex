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

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $usage = match (true) {
            $payload instanceof ChatResult, $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload->usage,
            default => null,
        };

        if ($usage !== null) {
            // Set the usage for the current step
            $config->context->getCurrentStep()->setUsage($usage);

            // Append the usage to the context so we can track usage as we move through the steps.
            $config->context->appendUsage($usage);
        }

        return $next($payload, $config);
    }
}
