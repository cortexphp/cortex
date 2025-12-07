<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware\Default;

use Closure;
use Override;
use Cortex\LLM\Data\ChatResult;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Agents\Middleware\AbstractMiddleware;
use Cortex\Agents\Contracts\AfterModelMiddleware;

class AppendUsageMiddleware extends AbstractMiddleware implements AfterModelMiddleware
{
    #[Override]
    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $usage = match (true) {
            $payload instanceof ChatResult => $payload->usage,
            $payload instanceof ChatGenerationChunk && $payload->usage !== null => $payload->usage,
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
