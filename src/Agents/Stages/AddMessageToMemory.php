<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;

class AddMessageToMemory implements Pipeable
{
    use CanPipe;

    public function __construct(
        protected ChatMemory $memory,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $message = match (true) {
            $payload instanceof ChatGeneration => $payload->message,
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload->message->cloneWithContent($payload->contentSoFar),
            $payload instanceof ChatResult => $payload->generation->message,
            default => null,
        };

        if ($message !== null) {
            // Add the message to the memory
            $this->memory->addMessage($message);

            // Set the message for the current step
            $config->context->getCurrentStep()->setAssistantMessage($message);

            // Set the message history in the context
            $config->context->setMessageHistory($this->memory->getMessages());
        }

        return $next($payload, $config);
    }
}
