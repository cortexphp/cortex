<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Generator;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\FinishReason;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Support\LazyCollection;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Concerns\HasStreamResponses;
use Cortex\LLM\Data\Messages\Content\TextContent;

/**
 * @extends LazyCollection<int, \Cortex\LLM\Data\ChatGenerationChunk>
 */
class ChatStreamResult extends LazyCollection
{
    use HasStreamResponses;

    /**
     * Stream only text chunks.
     */
    public function text(): self
    {
        return $this->filter(fn(ChatGenerationChunk $chunk): bool => $chunk->type->isText());
    }

    /**
     * Stream only chunks where delta content is not empty.
     */
    public function withoutEmptyDeltas(): self
    {
        return $this->reject(fn(ChatGenerationChunk $chunk): bool => match ($chunk->type) {
            ChunkType::TextDelta => $chunk->isTextEmpty(),
            ChunkType::ReasoningDelta => $chunk->isReasoningEmpty(),
            ChunkType::ToolInputDelta => $chunk->isToolInputEmpty(),
            default => false,
        });
    }

    /**
     * Stream without reasoning chunks.
     */
    public function withoutReasoning(): self
    {
        return $this->reject(fn(ChatGenerationChunk $chunk): bool => $chunk->type->isReasoning());
    }

    /**
     * Append the stream buffer to the result.
     */
    public function appendStreamBuffer(RuntimeConfig $config): self
    {
        return new self(function () use ($config): Generator {
            foreach ($this as $chunk) {
                yield $chunk;
            }

            // Drain items from the buffer and dispatch events for them
            if ($config->stream->isNotEmpty()) {
                foreach ($config->stream->drain() as $chunk) {
                    if (! $chunk instanceof ChatGenerationChunk) {
                        continue;
                    }

                    $shouldYieldBeforeEvent = ! $chunk->type->isEnd();

                    if ($shouldYieldBeforeEvent) {
                        $config->dispatchEvent(
                            event: new RuntimeConfigStreamChunk($config, $chunk),
                            dispatchToGlobalDispatcher: false,
                        );
                    }

                    yield $chunk;

                    if (! $shouldYieldBeforeEvent) {
                        $config->dispatchEvent(
                            event: new RuntimeConfigStreamChunk($config, $chunk),
                            dispatchToGlobalDispatcher: false,
                        );
                    }
                }
            }
        });
    }

    public static function fake(?string $string = null, ?ToolCallCollection $toolCalls = null): self
    {
        return new self(function () use ($string, $toolCalls) {
            $contentSoFar = '';
            $chunks = in_array($string, [null, '', '0'], true) ? [null] : preg_split('/(\s+)/', $string, -1, PREG_SPLIT_DELIM_CAPTURE);

            foreach ($chunks as $index => $chunk) {
                $contentSoFar .= $chunk;

                $isFinal = count($chunks) === $index + 1;

                $chunk = new ChatGenerationChunk(
                    type: ChunkType::TextDelta,
                    id: 'fake-' . $index,
                    message: new AssistantMessage($chunk, $toolCalls),
                    finishReason: $isFinal ? FinishReason::Stop : null,
                    usage: new Usage(
                        promptTokens: 0,
                        completionTokens: $index,
                        totalTokens: $index,
                    ),
                    contentSoFar: [new TextContent($contentSoFar)],
                    isFinal: $isFinal,
                );

                // $this->dispatchEvent(
                //     $chunk->isFinal
                //         ? new ChatModelEnd($chunk)
                //         : new ChatModelStream($chunk),
                // );

                yield $chunk;
            }
        });
    }
}
