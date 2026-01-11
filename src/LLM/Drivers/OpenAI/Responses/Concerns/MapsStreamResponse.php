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
use OpenAI\Responses\Responses\Streaming\ReasoningTextDelta;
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
            $contentSoFar = [];
            $currentTextContent = null;
            $currentReasoningContent = [];
            $toolCallsSoFar = [];
            $reasoningSoFar = [];
            $reasoningTextSoFar = [];
            $responseId = null;
            $responseModel = null;
            $responseCreatedAt = null;
            $responseUsage = null;
            $responseStatus = null;
            $messageId = null;
            $chatGenerationChunk = null;
            $isNewToolCall = false;

            yield from $this->streamBuffer?->drain() ?? [];

            /** @var \OpenAI\Responses\Responses\CreateStreamedResponse $streamChunk */
            foreach ($response as $streamChunk) {
                yield from $this->streamBuffer?->drain() ?? [];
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

                    // Extract tool calls from the completed response if present
                    // This ensures tool calls are included in the final chunk
                    foreach ($data->output as $outputItem) {
                        if ($outputItem instanceof OutputFunctionToolCall) {
                            $toolCallsSoFar[$outputItem->id] = [
                                'id' => $outputItem->id,
                                'function' => [
                                    'name' => $outputItem->name,
                                    'arguments' => $outputItem->arguments ?? '',
                                ],
                            ];

                            // If we have tool calls but no message ID yet, use the response ID as fallback
                            if ($messageId === null) {
                                $messageId = $responseId;
                            }
                        }
                    }
                }

                // Handle output items (message, tool calls, reasoning)
                if ($data instanceof OutputItem) {
                    $item = $data->item;

                    // Track message ID when we encounter a message item
                    if ($item instanceof OutputMessage) {
                        $messageId = $item->id;
                    }

                    // Track function tool calls - this indicates tool call start
                    if ($item instanceof OutputFunctionToolCall) {
                        $isNewToolCall = ! isset($toolCallsSoFar[$item->id]);
                        $toolCallsSoFar[$item->id] = [
                            'id' => $item->id,
                            'function' => [
                                'name' => $item->name,
                                'arguments' => $item->arguments ?? '',
                            ],
                        ];

                        // If we have tool calls but no message ID yet, use the response ID as fallback
                        // This handles cases where Responses API returns only tool calls without a message item
                        if ($messageId === null && $responseId !== null) {
                            $messageId = $responseId;
                        }
                    }

                    // Track reasoning blocks
                    if ($item instanceof OutputReasoning) {
                        $reasoningSoFar[$item->id] = [
                            'id' => $item->id,
                            'summary' => '',
                        ];

                        // Initialize ReasoningContent object
                        if (! isset($currentReasoningContent[$item->id])) {
                            $currentReasoningContent[$item->id] = new ReasoningContent('');
                        }
                    }
                }

                // Handle text deltas
                $currentDelta = null;

                if ($data instanceof OutputTextDelta) {
                    $currentDelta = $data->delta;

                    if ($currentTextContent === null) {
                        $currentTextContent = new TextContent($currentDelta);
                    } else {
                        $currentTextContent = $currentTextContent->append($currentDelta);
                    }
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

                // Handle reasoning text deltas (full reasoning content, not just summary)
                if ($data instanceof ReasoningTextDelta) {
                    $itemId = $data->itemId;

                    if (! isset($reasoningTextSoFar[$itemId])) {
                        $reasoningTextSoFar[$itemId] = '';
                    }

                    $reasoningTextSoFar[$itemId] .= $data->delta;

                    // Update or create ReasoningContent object
                    if (! isset($currentReasoningContent[$itemId])) {
                        $reasoningId = $reasoningSoFar[$itemId]['id'] ?? $itemId;
                        $currentReasoningContent[$itemId] = new ReasoningContent(
                            reasoning: $reasoningTextSoFar[$itemId],
                            metadata: [
                                'id' => $reasoningId,
                            ],
                        );
                    } else {
                        $currentReasoningContent[$itemId] = $currentReasoningContent[$itemId]->append($data->delta);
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
                                        $toolCall['function']['arguments'],
                                    ),
                                );
                            })
                            ->values()
                            ->all(),
                    );
                }

                // Determine finish reason
                $finishReason = $this->mapFinishReason($responseStatus);
                $isFinal = in_array($event, [
                    'response.completed',
                    'response.failed',
                    'response.incomplete',
                ], true);

                // Build current contentSoFar array including partial content being built
                // Clone content objects to avoid mutating references in previous chunks
                $currentContentSoFar = [...$contentSoFar];

                if ($currentTextContent !== null) {
                    $currentContentSoFar[] = new TextContent($currentTextContent->text);
                }

                foreach ($currentReasoningContent as $reasoningContent) {
                    $currentContentSoFar[] = new ReasoningContent(
                        reasoning: $reasoningContent->reasoning,
                        metadata: $reasoningContent->metadata,
                    );
                }

                // Finalize content when response is complete
                if ($isFinal) {
                    if ($currentTextContent !== null) {
                        $contentSoFar[] = $currentTextContent;
                        $currentTextContent = null;
                    }

                    foreach ($currentReasoningContent as $reasoningContent) {
                        $contentSoFar[] = $reasoningContent;
                    }

                    $currentReasoningContent = [];
                }

                // Determine chunk type
                // For output_item.added events, check if it's a new tool call to determine chunk type
                $contentSoFarString = $currentTextContent?->text ?? ''; // @phpstan-ignore nullsafe.neverNull
                $chunkType = $this->resolveResponsesChunkType(
                    $event,
                    $currentDelta,
                    $contentSoFarString,
                    $finishReason,
                    $event === 'response.output_item.added' && $isNewToolCall && $data instanceof OutputItem && $data->item instanceof OutputFunctionToolCall,
                );

                /** @var array<string, mixed>|null $rawChunk */
                $rawChunk = $this->includeRaw
                    ? $streamChunk->toArray()
                    : null;

                // Determine content for message - use delta for text deltas, null otherwise (matching Chat API pattern)
                // The accumulated content is tracked in contentSoFar, not in message->content
                $messageContent = $data instanceof OutputTextDelta ? $currentDelta : null;

                $chatGenerationChunk = new ChatGenerationChunk(
                    type: $chunkType,
                    id: $responseId,
                    message: new AssistantMessage(
                        content: $messageContent,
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
                    finishReason: $finishReason,
                    usage: $responseUsage,
                    contentSoFar: $currentContentSoFar,
                    isFinal: $isFinal,
                    rawChunk: $rawChunk,
                );

                $chatGenerationChunk = $this->applyOutputParserIfApplicable($chatGenerationChunk);

                $this->dispatchEvent(new ChatModelStream($this, $chatGenerationChunk));

                yield $chatGenerationChunk;

                // Reset tool call flag after processing
                $isNewToolCall = false;
            }

            yield from $this->streamBuffer?->drain() ?? [];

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
        bool $isNewToolCall = false,
    ): ChunkType {
        // Handle error events
        if ($event === 'error') {
            return ChunkType::Error;
        }

        // Final chunks based on response status
        if ($finishReason !== null) {
            return match ($finishReason) {
                FinishReason::ToolCalls => ChunkType::ToolInputEnd,
                default => ChunkType::MessageEnd,
            };
        }

        // Map event types to chunk types
        return match ($event) {
            // Response lifecycle events
            'response.created' => ChunkType::MessageStart,
            'response.in_progress' => ChunkType::MessageStart,
            'response.completed', 'response.failed', 'response.incomplete' => ChunkType::MessageEnd,

            // Output item events
            // When a function call is added, it's the start of tool input
            'response.output_item.added' => $isNewToolCall ? ChunkType::ToolInputStart : ChunkType::MessageStart,
            'response.output_item.done' => ChunkType::MessageEnd,

            // Content part events
            'response.content_part.added' => ChunkType::TextStart,
            'response.content_part.done' => ChunkType::TextEnd,

            // Text delta events
            'response.output_text.delta' => $contentSoFar === $currentDelta ? ChunkType::TextStart : ChunkType::TextDelta,
            'response.output_text.done' => ChunkType::TextEnd,
            'response.output_text.annotation.added' => ChunkType::TextDelta, // Annotation is part of text

            // Tool call events
            'response.function_call_arguments.delta' => ChunkType::ToolInputDelta,
            'response.function_call_arguments.done' => ChunkType::ToolInputEnd,

            // Reasoning events - summary
            'response.reasoning_summary_part.added' => ChunkType::ReasoningStart,
            'response.reasoning_summary_part.done' => ChunkType::ReasoningEnd,
            'response.reasoning_summary_text.delta' => ChunkType::ReasoningDelta,
            'response.reasoning_summary_text.done' => ChunkType::ReasoningEnd,

            // Reasoning events - full text
            'response.reasoning_text.delta' => ChunkType::ReasoningDelta,
            'response.reasoning_text.done' => ChunkType::ReasoningEnd,

            // Refusal events
            'response.refusal.delta' => ChunkType::TextDelta,
            'response.refusal.done' => ChunkType::MessageEnd,

            // Tool-specific events (file search, web search, code interpreter, etc.)
            // These are treated as tool calls, map to appropriate chunk types
            'response.file_search_call.in_progress',
            'response.file_search_call.searching' => ChunkType::ToolInputDelta,
            'response.file_search_call.completed' => ChunkType::ToolInputEnd,

            'response.web_search_call.in_progress',
            'response.web_search_call.searching' => ChunkType::ToolInputDelta,
            'response.web_search_call.completed' => ChunkType::ToolInputEnd,

            'response.code_interpreter_call.in_progress',
            'response.code_interpreter_call.running',
            'response.code_interpreter_call.interpreting' => ChunkType::ToolInputDelta,
            'response.code_interpreter_call.completed' => ChunkType::ToolInputEnd,
            'response.code_interpreter_call_code.delta' => ChunkType::ToolInputDelta,
            'response.code_interpreter_call_code.done' => ChunkType::ToolInputEnd,

            // MCP (Model Context Protocol) events - treat as tool calls
            'response.mcp_list_tools.in_progress',
            'response.mcp_list_tools.failed',
            'response.mcp_list_tools.completed' => ChunkType::ToolInputDelta,
            'response.mcp_call.in_progress',
            'response.mcp_call.failed',
            'response.mcp_call.completed' => ChunkType::ToolInputDelta,
            'response.mcp_call.arguments.delta',
            'response.mcp_call_arguments.delta' => ChunkType::ToolInputDelta,
            'response.mcp_call.arguments.done',
            'response.mcp_call_arguments.done' => ChunkType::ToolInputEnd,

            // Image generation events - treat as tool output
            'response.image_generation_call.in_progress',
            'response.image_generation_call.generating',
            'response.image_generation_call.completed',
            'response.image_generation_call.partial_image' => ChunkType::ToolOutputEnd,

            default => ChunkType::Custom,
        };
    }
}
