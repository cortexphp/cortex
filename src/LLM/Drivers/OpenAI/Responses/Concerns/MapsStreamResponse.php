<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use Generator;
use JsonException;
use DateTimeImmutable;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\ChatModelStream;
use Cortex\LLM\Enums\FinishReason;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\SDK\OpenAI\Contracts\StreamEvent;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\SDK\OpenAI\Data\Responses\ResponseStream;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\Error;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\MessageOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\ReasoningOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFailed;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseQueued;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCreated;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseIncomplete;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseRefusalDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseRefusalDelta;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\FunctionToolCallOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallFailed;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputItemDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseContentPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputItemAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseContentPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpListToolsFailed;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallArgumentsDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallArgumentsDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpListToolsCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpListToolsInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseWebSearchCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseWebSearchCallSearching;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFileSearchCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFileSearchCallSearching;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseWebSearchCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFileSearchCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningContentPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextAnnotationAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningContentPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallCodeDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallCodeDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallExecuting;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallGenerating;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallInterpreting;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallPartialImage;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsStreamResponse
{
    protected function mapStreamResponse(ResponseStream $response): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response): Generator {
            $this->resetStreamState();

            yield from $this->streamBuffer?->drain() ?? [];

            $chatGenerationChunk = null;
            $messageId = null;

            foreach ($response as $event) {
                yield from $this->streamBuffer?->drain() ?? [];

                $this->processStreamEvent($event);

                $messageId = $this->extractMessageId($event, $messageId);

                $chunkType = $this->mapChunkType($event);

                if ($chunkType === null) {
                    continue;
                }

                $chatGenerationChunk = $this->applyOutputParserIfApplicable(
                    $this->buildChunk($event, $chunkType, $messageId),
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

    /**
     * @var array<int, TextContent|ReasoningContent>
     */
    private array $completedContent = [];

    private ?TextContent $pendingTextContent = null;

    /**
     * @var array<string, ReasoningContent>
     */
    private array $pendingReasoningContent = [];

    /**
     * @var array<string, array{id: string, name: string, arguments: string}>
     */
    private array $toolCallsSoFar = [];

    /**
     * @var array<string, array{id: string, summary: string}>
     */
    private array $reasoningSoFar = [];

    /**
     * @var array<string, string>
     */
    private array $reasoningTextSoFar = [];

    private ?string $responseId = null;

    private ?string $responseModel = null;

    private ?int $responseCreatedAt = null;

    private ?Usage $responseUsage = null;

    private ?string $responseStatus = null;

    private bool $isNewToolCall = false;

    private bool $hasEmittedMessageStart = false;

    private bool $hasEmittedMessageEnd = false;

    private bool $hasOpenTextChunk = false;

    /**
     * @var array<string, bool>
     */
    private array $openToolCallChunks = [];

    /**
     * @var array<string, bool>
     */
    private array $openReasoningChunks = [];

    private function resetStreamState(): void
    {
        $this->completedContent = [];
        $this->pendingTextContent = null;
        $this->pendingReasoningContent = [];
        $this->toolCallsSoFar = [];
        $this->reasoningSoFar = [];
        $this->reasoningTextSoFar = [];
        $this->responseId = null;
        $this->responseModel = null;
        $this->responseCreatedAt = null;
        $this->responseUsage = null;
        $this->responseStatus = null;
        $this->isNewToolCall = false;
        $this->hasEmittedMessageStart = false;
        $this->hasEmittedMessageEnd = false;
        $this->hasOpenTextChunk = false;
        $this->openToolCallChunks = [];
        $this->openReasoningChunks = [];
    }

    private function processStreamEvent(StreamEvent $event): void
    {
        $this->trackResponseMetadata($event);
        $this->handleOutputItemEvents($event);
        $this->handleTextDelta($event);
        $this->handleFunctionCallArgumentsDelta($event);
        $this->handleReasoningSummaryTextDelta($event);
        $this->handleReasoningTextDelta($event);
        $this->handleTerminalEvent($event);
    }

    private function trackResponseMetadata(StreamEvent $event): void
    {
        $response = match (true) {
            $event instanceof ResponseCreated,
            $event instanceof ResponseInProgress,
            $event instanceof ResponseQueued,
            $event instanceof ResponseCompleted,
            $event instanceof ResponseFailed,
            $event instanceof ResponseIncomplete => $event->response,
            default => null,
        };

        if ($response === null) {
            return;
        }

        $this->responseId = $response->id;
        $this->responseModel = $response->model;
        $this->responseCreatedAt = (int) $response->createdAt->format('U');
        $this->responseStatus = $response->status;

        if ($response->usage->totalTokens > 0) {
            $this->responseUsage = $this->mapUsage($response->usage);
        }

        foreach ($response->output as $outputItem) {
            if ($outputItem instanceof FunctionToolCallOutputItem) {
                $this->toolCallsSoFar[$outputItem->id] = [
                    'id' => $outputItem->id,
                    'name' => $outputItem->name,
                    'arguments' => $outputItem->arguments,
                ];
            }
        }
    }

    private function handleOutputItemEvents(StreamEvent $event): void
    {
        if (! $event instanceof ResponseOutputItemAdded) {
            return;
        }

        $item = $event->item;

        if ($item instanceof FunctionToolCallOutputItem) {
            $this->isNewToolCall = ! isset($this->toolCallsSoFar[$item->id]);
            $this->toolCallsSoFar[$item->id] = [
                'id' => $item->id,
                'name' => $item->name,
                'arguments' => $item->arguments ?? '',
            ];
            $this->openToolCallChunks[$item->id] = true;
        }

        if ($item instanceof ReasoningOutputItem) {
            $this->reasoningSoFar[$item->id] = [
                'id' => $item->id,
                'summary' => '',
            ];
            $this->pendingReasoningContent[$item->id] ??= new ReasoningContent('');
        }
    }

    private function handleTextDelta(StreamEvent $event): void
    {
        if (! $event instanceof ResponseOutputTextDelta) {
            return;
        }

        if ($this->pendingTextContent === null) {
            $this->pendingTextContent = new TextContent($event->delta);
        } else {
            $this->pendingTextContent = $this->pendingTextContent->append($event->delta);
        }
    }

    private function handleFunctionCallArgumentsDelta(StreamEvent $event): void
    {
        if (! $event instanceof ResponseFunctionCallArgumentsDelta) {
            return;
        }

        if (isset($this->toolCallsSoFar[$event->itemId])) {
            $this->toolCallsSoFar[$event->itemId]['arguments'] .= $event->delta;
        }
    }

    private function handleReasoningSummaryTextDelta(StreamEvent $event): void
    {
        if (! $event instanceof ResponseReasoningSummaryTextDelta) {
            return;
        }

        if (isset($this->reasoningSoFar[$event->itemId])) {
            $this->reasoningSoFar[$event->itemId]['summary'] .= $event->delta;
        }
    }

    private function handleReasoningTextDelta(StreamEvent $event): void
    {
        if (! $event instanceof ResponseReasoningTextDelta) {
            return;
        }

        $itemId = $event->itemId;
        $this->reasoningTextSoFar[$itemId] = ($this->reasoningTextSoFar[$itemId] ?? '') . $event->delta;

        if (isset($this->pendingReasoningContent[$itemId])) {
            $this->pendingReasoningContent[$itemId] = $this->pendingReasoningContent[$itemId]->append($event->delta);
        } else {
            $this->pendingReasoningContent[$itemId] = new ReasoningContent(
                reasoning: $this->reasoningTextSoFar[$itemId],
                metadata: [
                    'id' => $this->reasoningSoFar[$itemId]['id'] ?? $itemId,
                ],
            );
        }
    }

    private function handleTerminalEvent(StreamEvent $event): void
    {
        if (! $this->isTerminalEvent($event)) {
            return;
        }

        if ($this->pendingTextContent !== null) {
            $this->completedContent[] = $this->pendingTextContent;
            $this->pendingTextContent = null;
        }

        array_push($this->completedContent, ...array_values($this->pendingReasoningContent));
        $this->pendingReasoningContent = [];
    }

    private function isTerminalEvent(StreamEvent $event): bool
    {
        return $event instanceof ResponseCompleted
            || $event instanceof ResponseFailed
            || $event instanceof ResponseIncomplete;
    }

    private function extractMessageId(StreamEvent $event, ?string $currentId): ?string
    {
        if ($event instanceof ResponseOutputItemAdded && $event->item instanceof MessageOutputItem) {
            return $event->item->id;
        }

        if ($currentId === null && $this->toolCallsSoFar !== [] && $this->responseId !== null) {
            return $this->responseId;
        }

        return $currentId;
    }

    /**
     * @return array<int, TextContent|ReasoningContent>
     */
    private function buildContentSnapshot(): array
    {
        $snapshot = [...$this->completedContent];

        if ($this->pendingTextContent !== null) {
            $snapshot[] = $this->pendingTextContent;
        }

        array_push($snapshot, ...array_values($this->pendingReasoningContent));

        return $snapshot;
    }

    private function buildToolCallCollection(): ?ToolCallCollection
    {
        if ($this->toolCallsSoFar === []) {
            return null;
        }

        return new ToolCallCollection(
            collect($this->toolCallsSoFar)
                ->map(function (array $toolCall): ToolCall {
                    try {
                        $arguments = json_decode((string) $toolCall['arguments'], true, 512, JSON_THROW_ON_ERROR);
                    } catch (JsonException) {
                        $arguments = [];
                    }

                    return new ToolCall(
                        $toolCall['id'],
                        new FunctionCall(
                            $toolCall['name'],
                            $arguments,
                            $toolCall['arguments'],
                        ),
                    );
                })
                ->values()
                ->all(),
        );
    }

    private function buildChunk(
        StreamEvent $event,
        ChunkType $chunkType,
        ?string $messageId,
    ): ChatGenerationChunk {
        $finishReason = $this->mapFinishReason($this->responseStatus);
        $isFinal = $this->isTerminalEvent($event);

        if ($isFinal && $finishReason !== null && $this->toolCallsSoFar !== []) {
            $finishReason = FinishReason::ToolCalls;
        }

        $messageContent = $event instanceof ResponseOutputTextDelta
            ? $event->delta
            : null;

        $meta = $event->meta();

        return new ChatGenerationChunk(
            type: $chunkType,
            id: $this->responseId,
            message: new AssistantMessage(
                content: $messageContent,
                toolCalls: $this->buildToolCallCollection(),
                metadata: new ResponseMetadata(
                    id: $this->responseId,
                    model: $this->responseModel ?? $this->model,
                    provider: $this->modelProvider,
                    finishReason: $isFinal ? $finishReason : null,
                    usage: $this->responseUsage,
                    processingTime: $meta?->processingTime,
                    providerMetadata: $meta->raw ?? [],
                ),
                id: $messageId,
            ),
            createdAt: $this->responseCreatedAt !== null
                ? DateTimeImmutable::createFromFormat('U', (string) $this->responseCreatedAt)
                : new DateTimeImmutable(),
            finishReason: $isFinal ? $finishReason : null,
            usage: $this->responseUsage,
            contentSoFar: $this->buildContentSnapshot(),
            isFinal: $isFinal,
            rawChunk: $this->includeRaw ? $event->raw() : null,
        );
    }

    protected function mapChunkType(StreamEvent $event): ?ChunkType
    {
        $type = match (true) {
            $event instanceof Error => ChunkType::Error,
            $event instanceof ResponseCreated,
            $event instanceof ResponseQueued,
            $event instanceof ResponseInProgress => $this->emitMessageStartOnce(),
            $event instanceof ResponseCompleted,
            $event instanceof ResponseFailed,
            $event instanceof ResponseIncomplete => $this->resolveTerminalChunkType(),
            $event instanceof ResponseOutputItemAdded => $this->resolveOutputItemAddedType($event),
            $event instanceof ResponseOutputItemDone => null,
            $event instanceof ResponseContentPartAdded => $this->openTextChunk(),
            $event instanceof ResponseContentPartDone => $this->closeTextChunk(),
            $event instanceof ResponseOutputTextDelta => $this->hasOpenTextChunk
                ? ChunkType::TextDelta
                : $this->openTextChunk(),
            $event instanceof ResponseOutputTextDone => $this->closeTextChunk(),
            $event instanceof ResponseOutputTextAnnotationAdded => ChunkType::TextDelta,
            $event instanceof ResponseRefusalDelta => $this->hasOpenTextChunk
                ? ChunkType::TextDelta
                : $this->openTextChunk(),
            $event instanceof ResponseRefusalDone => $this->closeTextChunk(),
            $event instanceof ResponseFunctionCallArgumentsDelta => ChunkType::ToolInputDelta,
            $event instanceof ResponseFunctionCallArgumentsDone => $this->closeToolCallChunk($event->itemId),
            $event instanceof ResponseReasoningSummaryPartAdded => $this->openReasoningChunk($event),
            $event instanceof ResponseReasoningSummaryPartDone => $this->closeReasoningChunk($event),
            $event instanceof ResponseReasoningSummaryTextDelta => $this->isReasoningChunkOpen($event)
                ? ChunkType::ReasoningDelta
                : $this->openReasoningChunk($event),
            $event instanceof ResponseReasoningSummaryTextDone => $this->closeReasoningChunk($event),
            $event instanceof ResponseReasoningContentPartAdded => $this->openReasoningChunk($event),
            $event instanceof ResponseReasoningContentPartDone => $this->closeReasoningChunk($event),
            $event instanceof ResponseReasoningTextDelta => $this->isReasoningChunkOpen($event)
                ? ChunkType::ReasoningDelta
                : $this->openReasoningChunk($event),
            $event instanceof ResponseReasoningTextDone => $this->closeReasoningChunk($event),
            $event instanceof ResponseFileSearchCallInProgress,
            $event instanceof ResponseFileSearchCallSearching => ChunkType::ToolInputDelta,
            $event instanceof ResponseFileSearchCallCompleted => ChunkType::ToolInputEnd,
            $event instanceof ResponseWebSearchCallInProgress,
            $event instanceof ResponseWebSearchCallSearching => ChunkType::ToolInputDelta,
            $event instanceof ResponseWebSearchCallCompleted => ChunkType::ToolInputEnd,
            $event instanceof ResponseCodeInterpreterCallInProgress,
            $event instanceof ResponseCodeInterpreterCallExecuting,
            $event instanceof ResponseCodeInterpreterCallInterpreting => ChunkType::ToolInputDelta,
            $event instanceof ResponseCodeInterpreterCallCompleted => ChunkType::ToolInputEnd,
            $event instanceof ResponseCodeInterpreterCallCodeDelta => ChunkType::ToolInputDelta,
            $event instanceof ResponseCodeInterpreterCallCodeDone => ChunkType::ToolInputEnd,
            $event instanceof ResponseMcpListToolsInProgress,
            $event instanceof ResponseMcpListToolsFailed,
            $event instanceof ResponseMcpListToolsCompleted => ChunkType::ToolInputDelta,
            $event instanceof ResponseMcpCallInProgress,
            $event instanceof ResponseMcpCallFailed,
            $event instanceof ResponseMcpCallCompleted => ChunkType::ToolInputDelta,
            $event instanceof ResponseMcpCallArgumentsDelta => ChunkType::ToolInputDelta,
            $event instanceof ResponseMcpCallArgumentsDone => ChunkType::ToolInputEnd,
            $event instanceof ResponseImageGenerationCallInProgress,
            $event instanceof ResponseImageGenerationCallGenerating,
            $event instanceof ResponseImageGenerationCallCompleted,
            $event instanceof ResponseImageGenerationCallPartialImage => ChunkType::ToolOutputEnd,
            default => ChunkType::Custom,
        };

        if ($event instanceof ResponseOutputItemAdded) {
            $this->isNewToolCall = false;
        }

        return $type;
    }

    private function resolveTerminalChunkType(): ?ChunkType
    {
        if ($this->hasEmittedMessageEnd) {
            return null;
        }

        $this->hasEmittedMessageEnd = true;

        return ChunkType::MessageEnd;
    }

    private function resolveOutputItemAddedType(ResponseOutputItemAdded $event): ?ChunkType
    {
        if ($this->isNewToolCall && $event->item instanceof FunctionToolCallOutputItem) {
            $this->openToolCallChunks[$event->item->id] = true;

            return ChunkType::ToolInputStart;
        }

        return null;
    }

    private function emitMessageStartOnce(): ?ChunkType
    {
        if ($this->hasEmittedMessageStart) {
            return null;
        }

        $this->hasEmittedMessageStart = true;

        return ChunkType::MessageStart;
    }

    private function openTextChunk(): ?ChunkType
    {
        if ($this->hasOpenTextChunk) {
            return null;
        }

        $this->hasOpenTextChunk = true;

        return ChunkType::TextStart;
    }

    private function closeTextChunk(): ?ChunkType
    {
        if (! $this->hasOpenTextChunk) {
            return null;
        }

        $this->hasOpenTextChunk = false;

        return ChunkType::TextEnd;
    }

    private function closeToolCallChunk(string $itemId): ?ChunkType
    {
        if (! ($this->openToolCallChunks[$itemId] ?? false)) {
            return null;
        }

        $this->openToolCallChunks[$itemId] = false;

        return ChunkType::ToolInputEnd;
    }

    private function openReasoningChunk(StreamEvent $event): ?ChunkType
    {
        $key = $this->reasoningChunkKey($event);

        if ($key === null) {
            return ChunkType::ReasoningStart;
        }

        if ($this->openReasoningChunks[$key] ?? false) {
            return null;
        }

        $this->openReasoningChunks[$key] = true;

        return ChunkType::ReasoningStart;
    }

    private function closeReasoningChunk(StreamEvent $event): ?ChunkType
    {
        $key = $this->reasoningChunkKey($event);

        if ($key === null) {
            return null;
        }

        if (! ($this->openReasoningChunks[$key] ?? false)) {
            return null;
        }

        $this->openReasoningChunks[$key] = false;

        return ChunkType::ReasoningEnd;
    }

    private function isReasoningChunkOpen(StreamEvent $event): bool
    {
        $key = $this->reasoningChunkKey($event);

        if ($key === null) {
            return false;
        }

        return (bool) ($this->openReasoningChunks[$key] ?? false);
    }

    private function reasoningChunkKey(StreamEvent $event): ?string
    {
        return match (true) {
            $event instanceof ResponseReasoningSummaryPartAdded,
            $event instanceof ResponseReasoningSummaryPartDone,
            $event instanceof ResponseReasoningSummaryTextDelta,
            $event instanceof ResponseReasoningSummaryTextDone => sprintf(
                'summary:%s:%d',
                $event->itemId,
                $event->summaryIndex,
            ),
            $event instanceof ResponseReasoningContentPartAdded,
            $event instanceof ResponseReasoningContentPartDone,
            $event instanceof ResponseReasoningTextDelta,
            $event instanceof ResponseReasoningTextDone => sprintf(
                'content:%s:%d',
                $event->itemId,
                $event->contentIndex,
            ),
            default => null,
        };
    }
}
