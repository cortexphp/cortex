<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use Generator;
use JsonException;
use DateTimeImmutable;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\ChatModelStream;
use Cortex\LLM\Enums\FinishReason;
use OpenAI\Responses\StreamResponse;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use OpenAI\Responses\Responses\CreateResponse;
use Cortex\LLM\Data\Messages\Content\TextContent;
use OpenAI\Responses\Responses\Output\OutputMessage;
use OpenAI\Responses\Responses\Streaming\OutputItem;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use OpenAI\Responses\Responses\Output\OutputReasoning;
use OpenAI\Responses\Responses\Streaming\OutputTextDelta;
use OpenAI\Responses\Responses\Output\OutputFunctionToolCall;
use OpenAI\Responses\Responses\Streaming\ReasoningSummaryTextDelta;
use OpenAI\Responses\Responses\Streaming\FunctionCallArgumentsDelta;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsStreamResponse
{
    /**
     * Map a streaming response to a ChatStreamResult.
     *
     * @param StreamResponse<\OpenAI\Responses\Responses\CreateStreamedResponse> $response
     *
     * @return \Cortex\LLM\Data\ChatStreamResult<\Cortex\LLM\Data\ChatGenerationChunk>
     */
    protected function mapStreamResponse(StreamResponse $response): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response): Generator {
            $contentSoFar = '';
            $toolCallsSoFar = [];
            $reasoningSoFar = [];
            $responseId = null;
            $responseModel = null;
            $responseCreatedAt = null;
            $responseUsage = null;
            $responseStatus = null;
            $messageId = null;
            $chatGenerationChunk = null;

            /** @var \OpenAI\Responses\Responses\CreateStreamedResponse $streamChunk */
            foreach ($response as $streamChunk) {
                $event = $streamChunk->event;
                $data = $streamChunk->response;

                // Track response-level metadata
                if ($data instanceof CreateResponse) {
                    $responseId = $data->id;
                    $responseModel = $data->model;
                    $responseCreatedAt = $data->createdAt;
                    $responseStatus = $data->status;

                    if ($data->usage !== null) {
                        $responseUsage = $this->mapUsage($data->usage);
                    }
                }

                // Handle output items (message, tool calls, reasoning)
                if ($data instanceof OutputItem) {
                    $item = $data->item;

                    // Track message ID when we encounter a message item
                    if ($item instanceof OutputMessage) {
                        $messageId = $item->id;
                    }

                    // Track function tool calls
                    if ($item instanceof OutputFunctionToolCall) {
                        $toolCallsSoFar[$item->id] = [
                            'id' => $item->id,
                            'function' => [
                                'name' => $item->name,
                                'arguments' => $item->arguments ?? '',
                            ],
                        ];
                    }

                    // Track reasoning blocks
                    if ($item instanceof OutputReasoning) {
                        $reasoningSoFar[$item->id] = [
                            'id' => $item->id,
                            'summary' => '',
                        ];
                    }
                }

                // Handle text deltas
                $currentDelta = null;

                if ($data instanceof OutputTextDelta) {
                    $currentDelta = $data->delta;
                    $contentSoFar .= $currentDelta;
                }

                // Handle function call arguments deltas
                if ($data instanceof FunctionCallArgumentsDelta) {
                    $itemId = $data->itemId;

                    if (isset($toolCallsSoFar[$itemId])) {
                        $toolCallsSoFar[$itemId]['function']['arguments'] .= $data->delta;
                    }
                }

                // Handle reasoning summary text deltas
                if ($data instanceof ReasoningSummaryTextDelta) {
                    $itemId = $data->itemId;

                    if (isset($reasoningSoFar[$itemId])) {
                        $reasoningSoFar[$itemId]['summary'] .= $data->delta;
                    }
                }

                // Build accumulated tool calls
                $accumulatedToolCalls = null;

                if ($toolCallsSoFar !== []) {
                    $accumulatedToolCalls = new ToolCallCollection(
                        collect($toolCallsSoFar)
                            ->map(function (array $toolCall): ToolCall {
                                try {
                                    $arguments = json_decode($toolCall['function']['arguments'], true, 512, JSON_THROW_ON_ERROR);
                                } catch (JsonException) {
                                    $arguments = [];
                                }

                                return new ToolCall(
                                    $toolCall['id'],
                                    new FunctionCall(
                                        $toolCall['function']['name'],
                                        $arguments,
                                    ),
                                );
                            })
                            ->values()
                            ->all(),
                    );
                }

                // Build content array with reasoning and text
                $content = [];
                foreach ($reasoningSoFar as $reasoning) {
                    $content[] = new ReasoningContent(
                        $reasoning['id'],
                        $reasoning['summary'],
                    );
                }

                if ($contentSoFar !== '') {
                    $content[] = new TextContent($contentSoFar);
                }

                // Determine finish reason
                $finishReason = static::mapFinishReason($responseStatus);
                $isFinal = in_array($event, [
                    'response.completed',
                    'response.failed',
                    'response.incomplete',
                ], true);

                // Determine chunk type
                $chunkType = $this->resolveResponsesChunkType($event, $currentDelta, $contentSoFar, $finishReason);

                /** @var array<string, mixed>|null $rawChunk */
                $rawChunk = $this->includeRaw
                    ? $streamChunk->toArray()
                    : null;

                $chatGenerationChunk = new ChatGenerationChunk(
                    id: $responseId ?? 'unknown',
                    message: new AssistantMessage(
                        content: $currentDelta,
                        toolCalls: $accumulatedToolCalls,
                        metadata: new ResponseMetadata(
                            id: $responseId,
                            model: $responseModel ?? $this->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $responseUsage,
                        ),
                        id: $messageId,
                    ),
                    createdAt: $responseCreatedAt !== null
                        ? DateTimeImmutable::createFromFormat('U', (string) $responseCreatedAt)
                        : new DateTimeImmutable(),
                    type: $chunkType,
                    finishReason: $finishReason,
                    usage: $responseUsage,
                    contentSoFar: $contentSoFar,
                    isFinal: $isFinal,
                    rawChunk: $rawChunk,
                );

                $chatGenerationChunk = $this->applyOutputParserIfApplicable($chatGenerationChunk);

                $this->dispatchEvent(new ChatModelStream($this, $chatGenerationChunk));

                yield $chatGenerationChunk;
            }

            $this->dispatchEvent(new ChatModelStreamEnd($this, $chatGenerationChunk));
        });
    }

    /**
     * Resolve the chunk type based on OpenAI Responses API streaming events.
     *
     * The Responses API uses structured event types that make chunk type detection
     * more straightforward than raw delta analysis. This method maps event types
     * to the appropriate ChunkType enum values.
     */
    protected function resolveResponsesChunkType(
        string $event,
        ?string $currentDelta,
        string $contentSoFar,
        ?FinishReason $finishReason,
    ): ChunkType {
        // Final chunks based on response status
        if ($finishReason !== null) {
            return match ($finishReason) {
                FinishReason::ToolCalls => ChunkType::ToolInputEnd,
                default => ChunkType::Done,
            };
        }

        // Map event types to chunk types
        return match ($event) {
            // Response lifecycle events
            'response.created' => ChunkType::MessageStart,
            'response.in_progress' => ChunkType::MessageStart,
            'response.completed', 'response.failed', 'response.incomplete' => ChunkType::Done,

            // Output item events
            'response.output_item.added' => ChunkType::MessageStart,
            'response.output_item.done' => ChunkType::MessageEnd,

            // Content part events
            'response.content_part.added' => ChunkType::TextStart,
            'response.content_part.done' => ChunkType::TextEnd,

            // Text delta events
            'response.output_text.delta' => $contentSoFar === $currentDelta ? ChunkType::TextStart : ChunkType::TextDelta,
            'response.output_text.done' => ChunkType::TextEnd,

            // Tool call events
            'response.function_call_arguments.delta' => ChunkType::ToolInputDelta,
            'response.function_call_arguments.done' => ChunkType::ToolInputEnd,

            // Reasoning events
            'response.reasoning_summary_part.added' => ChunkType::ReasoningStart,
            'response.reasoning_summary_part.done' => ChunkType::ReasoningEnd,
            'response.reasoning_summary_text.delta' => ChunkType::ReasoningDelta,
            'response.reasoning_summary_text.done' => ChunkType::ReasoningEnd,

            // Refusal events
            'response.refusal.delta' => ChunkType::TextDelta,
            'response.refusal.done' => ChunkType::Done,

            // Default fallback for unknown events
            default => ChunkType::TextDelta,
        };
    }
}
