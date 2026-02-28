<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Generator;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Contracts\ChatMemory;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;

class HandleToolCalls implements Pipeable
{
    use CanPipe;

    protected int $currentStep = 0;

    /**
     * @param Collection<int, \Cortex\LLM\Contracts\Tool> $tools
     * @param array<\Cortex\Contracts\Pipeable|\Closure> $executionStages
     */
    public function __construct(
        protected Collection $tools,
        protected ChatMemory $memory,
        protected array $executionStages,
        protected int $maxSteps,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return match (true) {
            // We trigger on isFinal (not ToolInputEnd) so that AddMessageToMemoryMiddleware
            // has already added the assistant message before we process tool calls.
            // We must check that message is AssistantMessage since ToolMessage doesn't have hasToolCalls()
            $payload instanceof ChatGenerationChunk && $payload->isFinal && $payload->message instanceof AssistantMessage && $payload->message->hasToolCalls() => $this->handleStreamingChunk($payload, $config, $next),
            $payload instanceof ChatStreamResult => $this->handleStreamingResult($payload),
            default => $this->handleNonStreaming($payload, $config, $next),
        };
    }

    /**
     * Handle streaming chunks (individual ChatGenerationChunk objects).
     */
    protected function handleStreamingChunk(ChatGenerationChunk $chunk, RuntimeConfig $config, Closure $next): mixed
    {
        $processedChunk = $next($chunk, $config);

        // Process tool calls if needed
        if ($chunk->message->hasToolCalls() && $this->currentStep++ < $this->maxSteps) {
            $nestedPayload = $this->processToolCalls($chunk, $config);

            if ($nestedPayload !== null) {
                // Return stream with ToolInputEnd chunk + nested stream
                // We need to recursively process nested chunks through handlePipeable
                // to handle any subsequent tool calls in the nested stream
                return new ChatStreamResult(function () use ($processedChunk, $nestedPayload, $config, $next): Generator {
                    if ($processedChunk instanceof ChatGenerationChunk) {
                        yield $processedChunk;
                    }

                    if ($nestedPayload instanceof ChatStreamResult) {
                        foreach ($nestedPayload as $nestedChunk) {
                            // Recursively process nested chunks to handle any tool calls
                            // This is critical for multi-step tool calling during streaming
                            $processedNestedChunk = $this->handlePipeable($nestedChunk, $config, $next);

                            // If the processed chunk is itself a stream (from recursive tool call handling),
                            // yield from it to flatten the stream
                            if ($processedNestedChunk instanceof ChatStreamResult) {
                                foreach ($processedNestedChunk as $recursiveChunk) {
                                    yield $recursiveChunk;
                                }
                            } else {
                                yield $processedNestedChunk;
                            }
                        }
                    }
                });
            }
        }

        return $processedChunk;
    }

    /**
     * Handle streaming results (ChatStreamResult from nested pipeline).
     */
    protected function handleStreamingResult(ChatStreamResult $result): ChatStreamResult
    {
        // This happens when we return a nested stream - AbstractLLM will handle it
        return $result;
    }

    /**
     * Handle non-streaming payloads (ChatResult, ChatGeneration, etc.).
     */
    protected function handleNonStreaming(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $generation = $this->getGeneration($payload);

        while ($generation?->message?->hasToolCalls() && $this->currentStep++ < $this->maxSteps) {
            $nestedPayload = $this->processToolCalls($generation, $config);

            if ($nestedPayload !== null) {
                // Update the generation so that the loop can check the new generation for tool calls
                $generation = $this->getGeneration($nestedPayload);
                $payload = $nestedPayload;
            }
        }

        return $next($payload, $config);
    }

    /**
     * Process tool calls and return the nested pipeline result.
     *
     * @return \Cortex\LLM\Data\ChatResult|\Cortex\LLM\Data\ChatStreamResult|null Returns null if no tool calls to process
     */
    protected function processToolCalls(ChatGeneration|ChatGenerationChunk $generation, RuntimeConfig $config): ChatResult|ChatStreamResult|null
    {
        $toolMessages = $generation->message->toolCalls->invokeAsToolMessages($this->tools, $config);

        if ($toolMessages->isEmpty()) {
            return null;
        }

        // @phpstan-ignore argument.type
        $toolMessages->each(function (ToolMessage $message) use ($config): void {
            $this->memory->addMessage($message);

            if ($config->streaming) {
                // Here we prepend the ToolOutputEnd chunk to the stream buffer so that
                // it lands before the StepEnd chunk.
                $config->stream->prepend(new ChatGenerationChunk(
                    type: ChunkType::ToolOutputEnd,
                    message: $message,
                ));
            }
        });

        $config->context->addNextStep();

        $nestedPipeline = new Pipeline(...$this->executionStages)
            ->enableStreaming($config->streaming);

        $nestedPayload = $nestedPipeline->invoke([
            'messages' => $this->memory->getMessages(),
            ...$this->memory->getVariables(),
        ], $config);

        // If the payload is a stream result, append any stream buffer chunks
        // (like StepStart/StepEnd) that were pushed during the nested pipeline execution
        if ($nestedPayload instanceof ChatStreamResult) {
            return $nestedPayload->appendStreamBuffer($config);
        }

        return $nestedPayload;
    }

    /**
     * Get the generation from the payload.
     */
    protected function getGeneration(mixed $payload): ChatGeneration|ChatGenerationChunk|null
    {
        return match (true) {
            $payload instanceof ChatGeneration => $payload,
            $payload instanceof ChatGenerationChunk && $payload->isFinal && $payload->message instanceof AssistantMessage && $payload->message->hasToolCalls() => $payload,
            $payload instanceof ChatResult => $payload->generation,
            default => null,
        };
    }
}
