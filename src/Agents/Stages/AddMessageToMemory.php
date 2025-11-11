<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Pipeline\RuntimeContext;
use Cortex\LLM\Data\ChatGenerationChunk;

class AddMessageToMemory implements Pipeable
{
    use CanPipe;

    public function __construct(
        protected ChatMemory $memory,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
    {
        $message = match (true) {
            $payload instanceof ChatGeneration => $payload->message,
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload->message->cloneWithContent($payload->contentSoFar),
            $payload instanceof ChatResult => $payload->generation->message,
            default => null,
        };

        if ($message !== null) {
            $this->memory->addMessage($message);
        }

        return $next($payload, $context);
    }
}
