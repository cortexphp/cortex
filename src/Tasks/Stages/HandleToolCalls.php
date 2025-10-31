<?php

declare(strict_types=1);

namespace Cortex\Tasks\Stages;

use Closure;
use Cortex\Pipeline;
use Cortex\Contracts\ChatMemory;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Support\Traits\CanPipe;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;

class HandleToolCalls implements Pipeable
{
    use CanPipe;

    protected int $iterations = 0;

    /**
     * @param Collection<int, \Cortex\LLM\Contracts\Tool> $tools
     */
    public function __construct(
        protected Collection $tools,
        protected ChatMemory $memory,
        protected Pipeline $executionPipeline,
        protected int $maxIterations,
    ) {}

    public function handlePipeable(mixed $payload, Closure $next): mixed
    {
        $generation = $this->getGeneration($payload);

        // if ($generation instanceof ChatStreamResult) {
        //     dump('generation is chat stream result');
        // }

        while ($generation?->message?->hasToolCalls() && $this->iterations++ < $this->maxIterations) {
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
                ]);

                // Update the generation so that the loop can check the new generation for tool calls.
                $generation = $this->getGeneration($payload);
            }
        }

        return $next($payload);
    }

    /**
     * Get the generation from the payload.
     */
    protected function getGeneration(mixed $payload): ChatGeneration|ChatGenerationChunk|null
    {
        // This is not ideal, since it's not going to stream the
        // tool calls as they come in, but rather wait until the end.
        // But it works for the purpose of this use case, since we're only
        // grabbing the last generation from the stream when the tool calls
        // have all streamed in
        // if ($payload instanceof ChatStreamResult) {
        // dump('generation received chat stream result');
        // $payload = $payload->last();

        // $payload = $payload->first(fn (ChatGenerationChunk $chunk) => $chunk->isFinal);
        // }

        return match (true) {
            $payload instanceof ChatGeneration => $payload,
            // When streaming, only the final chunk will contain the completed tool calls and content.
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload,
            $payload instanceof ChatResult => $payload->generation,
            default => null,
        };
    }
}
