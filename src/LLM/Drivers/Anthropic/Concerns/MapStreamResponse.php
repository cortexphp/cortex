<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use Generator;
use DateTimeImmutable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\MessageStream;
use Cortex\SDK\Anthropic\Data\Messages\TextContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\TextDelta;
use Cortex\SDK\Anthropic\Data\Messages\ToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\ThinkingDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\InputJsonDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\SignatureDelta;
use Cortex\SDK\Anthropic\Data\Messages\RedactedThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStart;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStart;

/** @mixin \Cortex\LLM\Drivers\Anthropic\AnthropicChat */
trait MapStreamResponse
{
    /**
     * Map a streaming response to a ChatStreamResult.
     *
     * @param \Cortex\SDK\Anthropic\Data\Messages\MessageStream<\Cortex\SDK\Anthropic\Contracts\StreamEvent> $response
     */
    protected function mapStreamResponse(MessageStream $response): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response): Generator {
            yield from $this->streamBuffer?->drain() ?? [];

            $contentSoFar = '';

            /** @var \Cortex\SDK\Anthropic\Contracts\StreamEvent $event */
            foreach ($response as $event) {
                yield from $this->streamBuffer?->drain() ?? [];

                $chunkType = $this->mapChunkType($event);

                if ($chunkType === null) {
                    continue;
                }

                $meta = $event->meta();

                $finishReason = $event instanceof MessageDelta
                    ? $this->mapFinishReason($event->stopReason)
                    : null;

                $contentSoFar .= $event instanceof ContentBlockDelta
                    ? ($event->delta instanceof TextDelta
                        ? $event->delta->text
                        : ($event->delta instanceof InputJsonDelta
                            ? $event->delta->partialJson
                            : $event->delta->thinking))
                    : '';

                $id = $event instanceof MessageStart
                    ? $event->message->id
                    : ($id ?? null);

                $usage = $event instanceof MessageDelta
                    ? $this->mapUsage($event->cumulativeUsage)
                    : null;

                $chatGenerationChunk = new ChatGenerationChunk(
                    type: $chunkType,
                    id: $id,
                    message: new AssistantMessage(
                        content: $event instanceof ContentBlockDelta
                            ? ($event->delta instanceof TextDelta
                                ? $event->delta->text
                                : null)
                            : null,
                        // toolCalls: $accumulatedToolCallsSoFar ?? null,
                        metadata: new ResponseMetadata(
                            id: $id,
                            model: $this->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $usage,
                        ),
                    ),
                    createdAt: $meta?->createdAt ?? new DateTimeImmutable(),
                    finishReason: $finishReason,
                    usage: $usage,
                    contentSoFar: $contentSoFar,
                    isFinal: $usage !== null,
                    rawChunk: $this->includeRaw ? $event->raw() : null,
                );

                yield $chatGenerationChunk;
            }

            yield from $this->streamBuffer?->drain() ?? [];
        });
    }

    protected function mapChunkType(StreamEvent $event): ?ChunkType
    {
        if ($event instanceof MessageStart) {
            return ChunkType::MessageStart;
        }

        if ($event instanceof MessageStop) {
            return null;
        }

        if ($event instanceof ContentBlockStart) {
            return match (get_class($event->contentBlock)) {
                TextContentBlock::class => ChunkType::TextStart,
                ThinkingContentBlock::class => ChunkType::ReasoningStart,
                RedactedThinkingContentBlock::class => ChunkType::ReasoningStart,
                ToolUseContentBlock::class => ChunkType::ToolInputStart,
                default => null,
            };
        }

        if ($event instanceof ContentBlockDelta) {
            return match (get_class($event->delta)) {
                TextDelta::class => ChunkType::TextDelta,
                ThinkingDelta::class => ChunkType::ReasoningDelta,
                InputJsonDelta::class => ChunkType::ToolInputDelta,
                default => null,
            };
        }

        if ($event instanceof ContentBlockStop) {

            return ChunkType::TextEnd;
            // return match (get_class($event->contentBlock)) {
            //     TextContentBlock::class => ChunkType::TextEnd,
            //     ThinkingContentBlock::class => ChunkType::ReasoningEnd,
            //     RedactedThinkingContentBlock::class => ChunkType::ReasoningEnd,
            //     ToolUseContentBlock::class => ChunkType::ToolInputEnd,
            // };
        }

        return ChunkType::Custom;
    }
}
