<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\Support\Traits\CanPipe;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Pipeline\RuntimeContext;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;

class HandleToolCalls implements Pipeable
{
    use CanPipe;

    protected int $currentStep = 0;

    /**
     * @param Collection<int, \Cortex\LLM\Contracts\Tool> $tools
     */
    public function __construct(
        protected Collection $tools,
        protected ChatMemory $memory,
        protected Pipeline $executionPipeline,
        protected int $maxSteps,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
    {
        $generation = $this->getGeneration($payload);

        while ($generation?->message?->hasToolCalls() && $this->currentStep++ < $this->maxSteps) {
            // Get the results of the tool calls, represented as tool messages.
            $toolMessages = $generation->message->toolCalls->invokeAsToolMessages($this->tools);

            // If there are any tool messages, add them to the memory.
            // And send them to the execution pipeline to get a new generation.
            if ($toolMessages->isNotEmpty()) {
                // @phpstan-ignore argument.type
                $toolMessages->each(fn(ToolMessage $message) => $this->memory->addMessage($message));

                // Send the tool messages to the execution pipeline to get a new generation.
                $payload = $this->executionPipeline->invoke([
                    'messages' => $this->memory->getMessages(),
                    ...$this->memory->getVariables(),
                ], $context);

                // Update the generation so that the loop can check the new generation for tool calls.
                $generation = $this->getGeneration($payload);
            }
        }

        return $next($payload, $context);
    }

    /**
     * Get the generation from the payload.
     */
    protected function getGeneration(mixed $payload): ChatGeneration|ChatGenerationChunk|null
    {
        return match (true) {
            $payload instanceof ChatGeneration => $payload,
            // When streaming, only the final chunk will contain the completed tool calls and content.
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload,
            $payload instanceof ChatResult => $payload->generation,
            default => null,
        };
    }
}
