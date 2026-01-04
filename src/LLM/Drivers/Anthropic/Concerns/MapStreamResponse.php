<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use Generator;
use DateTimeImmutable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\ChatModelStream;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\SDK\Anthropic\Data\Messages\MessageStream;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\TextDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\ThinkingDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\InputJsonDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\SignatureDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStart;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\TextContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\ToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStop;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\ThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStart;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\ServerToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\RedactedThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\WebSearchToolResultContentBlock;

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

            $contentSoFar = [];
            $currentTextContent = null;
            $currentReasoningContent = null;
            $chatGenerationChunk = null;
            /** @var array<int, class-string<\Cortex\SDK\Anthropic\Contracts\ContentBlock>> $contentBlocksByIndex */
            $contentBlocksByIndex = [];

            /** @var \Cortex\SDK\Anthropic\Contracts\StreamEvent $event */
            foreach ($response as $event) {
                yield from $this->streamBuffer?->drain() ?? [];

                $chunkType = $this->mapChunkType($event, $contentBlocksByIndex);

                if ($chunkType === null) {
                    continue;
                }

                $meta = $event->meta();

                $finishReason = $event instanceof MessageDelta
                    ? $this->mapFinishReason($event->stopReason)
                    : null;

                // Handle ContentBlockStart - initialize new content objects
                if ($event instanceof ContentBlockStart) {
                    $contentBlocksByIndex[$event->index] = $event->contentBlock::class;

                    if ($event->contentBlock instanceof TextContentBlock) {
                        $currentTextContent = new TextContent($event->contentBlock->text);
                    } elseif ($event->contentBlock instanceof ThinkingContentBlock) {
                        $currentReasoningContent = new ReasoningContent(
                            $event->contentBlock->signature,
                            $event->contentBlock->thinking,
                        );
                    } elseif ($event->contentBlock instanceof RedactedThinkingContentBlock) {
                        // For redacted thinking, we might use the data field as id
                        $currentReasoningContent = new ReasoningContent(
                            $event->contentBlock->data,
                            $event->contentBlock->text,
                        );
                    }
                }

                // Handle ContentBlockDelta - append incremental content
                if ($event instanceof ContentBlockDelta) {
                    if ($event->delta instanceof TextDelta && $currentTextContent !== null) {
                        $currentTextContent = $currentTextContent->append($event->delta->text);
                    } elseif ($event->delta instanceof ThinkingDelta && $currentReasoningContent !== null) {
                        $currentReasoningContent = $currentReasoningContent->append($event->delta->thinking);
                    } elseif ($event->delta instanceof SignatureDelta && $currentReasoningContent !== null) {
                        // Update the ID if signature delta comes after content block start
                        $currentReasoningContent = new ReasoningContent(
                            $event->delta->signature,
                            $currentReasoningContent->reasoning,
                        );
                    }
                }

                // Handle ContentBlockStop - finalize and add to contentSoFar
                if ($event instanceof ContentBlockStop) {
                    if ($currentTextContent !== null) {
                        $contentSoFar[] = $currentTextContent;
                        $currentTextContent = null;
                    } elseif ($currentReasoningContent !== null) {
                        $contentSoFar[] = $currentReasoningContent;
                        $currentReasoningContent = null;
                    }
                }

                // Build current contentSoFar array including partial content being built
                // Clone content objects to avoid mutating references in previous chunks
                $currentContentSoFar = [...$contentSoFar];

                if ($currentTextContent !== null) {
                    $currentContentSoFar[] = new TextContent($currentTextContent->text);
                } elseif ($currentReasoningContent !== null) {
                    $currentContentSoFar[] = new ReasoningContent($currentReasoningContent->id, $currentReasoningContent->reasoning);
                }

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
                    createdAt: $meta->createdAt ?? new DateTimeImmutable(),
                    finishReason: $finishReason,
                    usage: $usage,
                    contentSoFar: $currentContentSoFar,
                    isFinal: $usage !== null,
                    rawChunk: $this->includeRaw ? $event->raw() : null,
                );

                $chatGenerationChunk = $this->applyOutputParserIfApplicable($chatGenerationChunk);

                $this->dispatchEvent(new ChatModelStream($this, $chatGenerationChunk));

                yield $chatGenerationChunk;
            }

            yield from $this->streamBuffer?->drain() ?? [];

            if ($chatGenerationChunk !== null) {
                $this->dispatchEvent(new ChatModelStreamEnd($this, $chatGenerationChunk));
            }
        });
    }

    /**
     * @param array<int, class-string<\Cortex\SDK\Anthropic\Contracts\ContentBlock>> $contentBlocksByIndex
     */
    protected function mapChunkType(StreamEvent $event, array $contentBlocksByIndex = []): ?ChunkType
    {
        if ($event instanceof MessageStart) {
            return ChunkType::MessageStart;
        }

        if ($event instanceof MessageStop) {
            return null;
        }

        if ($event instanceof ContentBlockStart) {
            return match ($event->contentBlock::class) {
                TextContentBlock::class => ChunkType::TextStart,
                ThinkingContentBlock::class => ChunkType::ReasoningStart,
                RedactedThinkingContentBlock::class => ChunkType::ReasoningStart,
                ToolUseContentBlock::class => ChunkType::ToolInputStart,
                default => null,
            };
        }

        if ($event instanceof ContentBlockDelta) {
            return match ($event->delta::class) {
                TextDelta::class => ChunkType::TextDelta,
                ThinkingDelta::class => ChunkType::ReasoningDelta,
                InputJsonDelta::class => ChunkType::ToolInputDelta,
                default => null,
            };
        }

        if ($event instanceof ContentBlockStop) {
            $contentBlockClass = $contentBlocksByIndex[$event->index] ?? null;

            return match ($contentBlockClass) {
                TextContentBlock::class => ChunkType::TextEnd,
                ThinkingContentBlock::class, RedactedThinkingContentBlock::class => ChunkType::ReasoningEnd,
                ToolUseContentBlock::class => ChunkType::ToolInputEnd,
                WebSearchToolResultContentBlock::class, ServerToolUseContentBlock::class => ChunkType::ToolOutputEnd,
                default => ChunkType::TextEnd,
            };
        }

        return ChunkType::Custom;
    }
}
