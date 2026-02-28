<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use Generator;
use DateTimeImmutable;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\ChatModelStream;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\OutputParsers\JsonOutputParser;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\SDK\Anthropic\Data\Messages\MessageStream;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\TextDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\ThinkingDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\InputJsonDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\SignatureDelta;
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
     * @var array<int, TextContent|ReasoningContent>
     */
    private array $completedContent = [];

    private ?TextContent $pendingTextContent = null;

    private ?ReasoningContent $pendingReasoningContent = null;

    /**
     * @var array<int, class-string<\Cortex\SDK\Anthropic\Contracts\ContentBlock>>
     */
    private array $contentBlockTypes = [];

    /**
     * @var array<int, ToolCall>
     */
    private array $completedToolCalls = [];

    /**
     * @var array{id: string, name: string, partialJson: string}|null
     */
    private ?array $pendingToolCall = null;

    private ?int $pendingToolCallIndex = null;

    /**
     * Map a streaming response to a ChatStreamResult.
     *
     * @param \Cortex\SDK\Anthropic\Data\Messages\MessageStream<\Cortex\SDK\Anthropic\Contracts\StreamEvent> $response
     */
    protected function mapStreamResponse(MessageStream $response, bool $isCached = false): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response, $isCached): Generator {
            $this->resetStreamState();

            yield from $this->streamBuffer?->drain() ?? [];

            $chatGenerationChunk = null;
            $messageId = null;

            foreach ($response as $event) {
                yield from $this->streamBuffer?->drain() ?? [];

                $chunkType = $this->mapChunkType($event, $this->contentBlockTypes);

                if ($chunkType === null) {
                    continue;
                }

                $messageId = $this->extractMessageId($event, $messageId);

                $this->processStreamEvent($event);

                $chatGenerationChunk = $this->applyOutputParserIfApplicable(
                    $this->buildChunk($event, $chunkType, $messageId, $isCached),
                );

                $this->dispatchEvent(new ChatModelStream($this, $chatGenerationChunk));

                yield $chatGenerationChunk;
            }

            yield from $this->streamBuffer?->drain() ?? [];

            if ($chatGenerationChunk !== null) {
                $this->dispatchEvent(new ChatModelStreamEnd($this, $chatGenerationChunk));
            }
        });
    }

    private function resetStreamState(): void
    {
        $this->completedContent = [];
        $this->pendingTextContent = null;
        $this->pendingReasoningContent = null;
        $this->contentBlockTypes = [];
        $this->completedToolCalls = [];
        $this->pendingToolCall = null;
        $this->pendingToolCallIndex = null;
    }

    private function processStreamEvent(StreamEvent $event): void
    {
        match (true) {
            $event instanceof ContentBlockStart => $this->handleContentBlockStart($event),
            $event instanceof ContentBlockDelta => $this->handleContentBlockDelta($event),
            $event instanceof ContentBlockStop => $this->handleContentBlockStop($event),
            default => null,
        };
    }

    private function handleContentBlockStart(ContentBlockStart $event): void
    {
        $this->contentBlockTypes[$event->index] = $event->contentBlock::class;

        match (true) {
            $event->contentBlock instanceof TextContentBlock => $this->pendingTextContent = new TextContent($event->contentBlock->text),
            $event->contentBlock instanceof ThinkingContentBlock => $this->pendingReasoningContent = new ReasoningContent(
                reasoning: $event->contentBlock->thinking,
                metadata: [
                    'signature' => $event->contentBlock->signature,
                    'type' => 'thinking',
                ],
            ),
            $event->contentBlock instanceof RedactedThinkingContentBlock => $this->pendingReasoningContent = new ReasoningContent(
                reasoning: $event->contentBlock->data,
                metadata: [
                    'text' => $event->contentBlock->text,
                    'type' => 'redacted_thinking',
                ],
            ),
            $event->contentBlock instanceof ToolUseContentBlock => $this->startToolCall($event),
            default => null,
        };
    }

    private function startToolCall(ContentBlockStart $event): void
    {
        /** @var ToolUseContentBlock $contentBlock */
        $contentBlock = $event->contentBlock;

        $this->pendingToolCall = [
            'id' => $contentBlock->id,
            'name' => $contentBlock->name,
            'partialJson' => '',
        ];
        $this->pendingToolCallIndex = $event->index;
    }

    private function handleContentBlockDelta(ContentBlockDelta $event): void
    {
        match (true) {
            $event->delta instanceof TextDelta && $this->pendingTextContent !== null => $this->pendingTextContent = $this->pendingTextContent->append($event->delta->text),
            $event->delta instanceof ThinkingDelta && $this->pendingReasoningContent !== null => $this->pendingReasoningContent = $this->pendingReasoningContent->append($event->delta->thinking),
            $event->delta instanceof SignatureDelta && $this->pendingReasoningContent !== null => $this->pendingReasoningContent = new ReasoningContent(
                reasoning: $this->pendingReasoningContent->reasoning,
                metadata: array_merge($this->pendingReasoningContent->metadata, [
                    'signature' => $event->delta->signature,
                ]),
            ),
            $event->delta instanceof InputJsonDelta && $this->pendingToolCall !== null => $this->pendingToolCall['partialJson'] .= $event->delta->partialJson,
            default => null,
        };
    }

    private function handleContentBlockStop(ContentBlockStop $event): void
    {
        if ($this->pendingTextContent !== null) {
            $this->completedContent[] = $this->pendingTextContent;
            $this->pendingTextContent = null;

            return;
        }

        if ($this->pendingReasoningContent !== null) {
            $this->completedContent[] = $this->pendingReasoningContent;
            $this->pendingReasoningContent = null;

            return;
        }

        if ($this->pendingToolCall !== null && $this->pendingToolCallIndex === $event->index) {
            $this->finalizeToolCall();
        }
    }

    private function finalizeToolCall(): void
    {
        if ($this->pendingToolCall === null) {
            return;
        }

        $this->completedToolCalls[] = new ToolCall(
            $this->pendingToolCall['id'],
            new FunctionCall(
                $this->pendingToolCall['name'],
                $this->parseJsonSafely($this->pendingToolCall['partialJson']),
                $this->pendingToolCall['partialJson'],
            ),
        );

        $this->pendingToolCall = null;
        $this->pendingToolCallIndex = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonSafely(string $json): array
    {
        if ($json === '') {
            return [];
        }

        try {
            return new JsonOutputParser()->parse($json);
        } catch (OutputParserException) {
            return [];
        }
    }

    private function extractMessageId(StreamEvent $event, ?string $currentId): ?string
    {
        return $event instanceof MessageStart
            ? $event->message->id
            : $currentId;
    }

    /**
     * @return array<int, TextContent|ReasoningContent>
     */
    private function buildContentSnapshot(): array
    {
        $snapshot = [...$this->completedContent];

        if ($this->pendingTextContent !== null) {
            $snapshot[] = new TextContent($this->pendingTextContent->text);
        } elseif ($this->pendingReasoningContent !== null) {
            $snapshot[] = new ReasoningContent(
                reasoning: $this->pendingReasoningContent->reasoning,
                metadata: $this->pendingReasoningContent->metadata,
            );
        }

        return $snapshot;
    }

    private function buildToolCallCollection(): ?ToolCallCollection
    {
        $toolCalls = [...$this->completedToolCalls];

        if ($this->pendingToolCall !== null) {
            $toolCalls[] = new ToolCall(
                $this->pendingToolCall['id'],
                new FunctionCall(
                    $this->pendingToolCall['name'],
                    $this->parseJsonSafely($this->pendingToolCall['partialJson']),
                    $this->pendingToolCall['partialJson'],
                ),
            );
        }

        return $toolCalls !== [] ? new ToolCallCollection($toolCalls) : null;
    }

    private function extractContentDelta(StreamEvent $event): TextContent|ReasoningContent|null
    {
        if (! $event instanceof ContentBlockDelta) {
            return null;
        }

        return match (true) {
            $event->delta instanceof TextDelta => new TextContent($event->delta->text),
            $event->delta instanceof ThinkingDelta => new ReasoningContent($event->delta->thinking),
            default => null,
        };
    }

    private function buildChunk(
        StreamEvent $event,
        ChunkType $chunkType,
        ?string $messageId,
        bool $isCached = false,
    ): ChatGenerationChunk {
        $finishReason = $event instanceof MessageDelta
            ? $this->mapFinishReason($event->stopReason)
            : null;

        $usage = $event instanceof MessageDelta
            ? $this->mapUsage($event->cumulativeUsage)
            : null;

        $meta = $event->meta();

        return new ChatGenerationChunk(
            type: $chunkType,
            id: $messageId,
            message: new AssistantMessage(
                content: [$this->extractContentDelta($event)],
                toolCalls: $this->buildToolCallCollection(),
                metadata: new ResponseMetadata(
                    id: $messageId,
                    model: $this->model,
                    provider: $this->modelProvider,
                    finishReason: $finishReason,
                    usage: $usage,
                    processingTime: $meta?->processingTime,
                    providerMetadata: $meta->raw ?? [],
                ),
                id: $messageId,
            ),
            createdAt: $meta->createdAt ?? new DateTimeImmutable(),
            finishReason: $finishReason,
            usage: $usage,
            contentSoFar: $this->buildContentSnapshot(),
            isFinal: $usage !== null,
            rawChunk: $this->includeRaw ? $event->raw() : null,
            metadata: [
                'is_cached' => $isCached,
            ],
        );
    }

    /**
     * @param array<int, class-string<\Cortex\SDK\Anthropic\Contracts\ContentBlock>> $contentBlocksByIndex
     */
    protected function mapChunkType(StreamEvent $event, array $contentBlocksByIndex = []): ?ChunkType
    {
        return match (true) {
            $event instanceof MessageStart => ChunkType::MessageStart,
            $event instanceof MessageDelta => ChunkType::MessageEnd,
            $event instanceof ContentBlockStart => $this->mapContentBlockStartType($event),
            $event instanceof ContentBlockDelta => $this->mapContentBlockDeltaType($event),
            $event instanceof ContentBlockStop => $this->mapContentBlockStopType($event, $contentBlocksByIndex),
            default => null,
        };
    }

    private function mapContentBlockStartType(ContentBlockStart $event): ?ChunkType
    {
        return match ($event->contentBlock::class) {
            TextContentBlock::class => ChunkType::TextStart,
            ThinkingContentBlock::class, RedactedThinkingContentBlock::class => ChunkType::ReasoningStart,
            ToolUseContentBlock::class => ChunkType::ToolInputStart,
            default => null,
        };
    }

    private function mapContentBlockDeltaType(ContentBlockDelta $event): ?ChunkType
    {
        return match ($event->delta::class) {
            TextDelta::class => ChunkType::TextDelta,
            ThinkingDelta::class => ChunkType::ReasoningDelta,
            InputJsonDelta::class => ChunkType::ToolInputDelta,
            default => null,
        };
    }

    /**
     * @param array<int, class-string<\Cortex\SDK\Anthropic\Contracts\ContentBlock>> $contentBlocksByIndex
     */
    private function mapContentBlockStopType(ContentBlockStop $event, array $contentBlocksByIndex): ChunkType
    {
        $contentBlockClass = $contentBlocksByIndex[$event->index] ?? null;

        return match ($contentBlockClass) {
            TextContentBlock::class => ChunkType::TextEnd,
            ThinkingContentBlock::class, RedactedThinkingContentBlock::class => ChunkType::ReasoningEnd,
            ToolUseContentBlock::class => ChunkType::ToolInputEnd,
            WebSearchToolResultContentBlock::class, ServerToolUseContentBlock::class => ChunkType::ToolOutputEnd,
            default => ChunkType::TextEnd,
        };
    }
}
