<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware\Default;

use Closure;
use Override;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Agents\Middleware\AbstractMiddleware;
use Cortex\Agents\Contracts\AfterModelMiddleware;

class AddMessageToMemoryMiddleware extends AbstractMiddleware implements AfterModelMiddleware
{
    public function __construct(
        protected ChatMemory $memory,
    ) {}

    #[Override]
    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $generation = match (true) {
            $payload instanceof ChatGeneration => $payload,
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload,
            $payload instanceof ChatResult => $payload->generation,
            default => null,
        };

        if ($generation !== null) {
            $message = $generation instanceof ChatGenerationChunk
                ? $generation->message->cloneWithContent($generation->contentSoFar)
                : $generation->message;

            // Add the message to the memory
            $this->memory->addMessage($message);

            // Set the message and parsed output for the current step
            $config->context->getCurrentStep()
                ->setAssistantMessage($message)
                ->setParsedOutput($generation->parsedOutput);

            // Set the message history in the context
            $config->context->setMessageHistory($this->memory->getMessages());
        }

        return $next($payload, $config);
    }
}
