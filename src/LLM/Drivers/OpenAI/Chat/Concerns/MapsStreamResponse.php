<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Chat\Concerns;

use Generator;
use DateTimeImmutable;
use Cortex\LLM\Data\Usage;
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
use Cortex\OutputParsers\JsonOutputParser;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use OpenAI\Responses\Chat\CreateStreamedResponseChoice;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat */
trait MapsStreamResponse
{
    /**
     * Map a streaming response to a ChatStreamResult.
     *
     * @param StreamResponse<\OpenAI\Responses\Chat\CreateStreamedResponse> $response
     *
     * @return \Cortex\LLM\Data\ChatStreamResult<\Cortex\LLM\Data\ChatGenerationChunk>
     */
    protected function mapStreamResponse(StreamResponse $response): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response): Generator {
            $contentSoFar = [];
            $currentTextContent = null;
            $toolCallsSoFar = [];
            $isActiveText = false;
            $finishReason = null;
            $chunkType = null;
            $isLastContentChunk = false;
            $chatGenerationChunk = null;

            yield from $this->streamBuffer?->drain() ?? [];

            /** @var \OpenAI\Responses\Chat\CreateStreamedResponse $chunk */
            foreach ($response as $chunk) {
                yield from $this->streamBuffer?->drain() ?? [];

                $usage = $this->mapUsage($chunk->usage);

                // There may not be a choice, when for example the usage is returned at the end of the stream.
                if ($chunk->choices !== []) {
                    /** @var \OpenAI\Responses\Chat\CreateStreamedResponseChoice $choice */
                    $choice = $chunk->choices[0];

                    $finishReason = $this->mapFinishReason($choice->finishReason ?? null);

                    // Determine chunk type BEFORE updating tracking state
                    $chunkType = $this->resolveOpenAIChunkType(
                        $choice,
                        $finishReason,
                        $toolCallsSoFar,
                        $isActiveText,
                        $usage,
                    );

                    // Hack to push the delta from TextStart to TextDelta
                    if ($chunkType === ChunkType::TextStart) {
                        $this->streamBuffer?->push(new ChatGenerationChunk(
                            type: ChunkType::TextDelta,
                            id: $chunk->id,
                            message: new AssistantMessage(
                                content: $choice->delta->content,
                                metadata: new ResponseMetadata(
                                    id: $chunk->id,
                                    model: $this->model,
                                    provider: $this->modelProvider,
                                    finishReason: $finishReason,
                                    usage: $usage,
                                ),
                                id: $chunk->id,
                            ),
                            createdAt: DateTimeImmutable::createFromFormat('U', (string) $chunk->created),
                            finishReason: $finishReason,
                            usage: $usage,
                            contentSoFar: [],
                            isFinal: false,
                            rawChunk: $this->includeRaw ? $chunk->toArray() : null,
                        ));
                    }

                    // Handle text content - initialize or append
                    if ($choice->delta->content !== null) {
                        if ($currentTextContent === null) {
                            $currentTextContent = new TextContent($choice->delta->content);
                        } else {
                            $currentTextContent = $currentTextContent->append($choice->delta->content);
                        }
                    }

                    // Track tool calls across chunks
                    foreach ($choice->delta->toolCalls as $toolCall) {
                        $index = $toolCall->index ?? 0;

                        // Tool call start: OpenAI returns all information except the arguments in the first chunk
                        if (! isset($toolCallsSoFar[$index])) {
                            if ($toolCall->id !== null && $toolCall->function->name !== null) {
                                $toolCallsSoFar[$index] = [
                                    'id' => $toolCall->id,
                                    'function' => [
                                        'name' => $toolCall->function->name,
                                        'arguments' => $toolCall->function->arguments ?? '',
                                    ],
                                    'hasFinished' => false,
                                ];

                                // Check if tool call is complete (some providers send the full tool call in one chunk)
                                if ($this->isParsableJson($toolCallsSoFar[$index]['function']['arguments'])) {
                                    $toolCallsSoFar[$index]['hasFinished'] = true;
                                }
                            }

                            continue;
                        }

                        // Existing tool call, merge if not finished
                        if ($toolCallsSoFar[$index]['hasFinished']) {
                            continue;
                        }

                        if ($toolCall->function->arguments !== '') {
                            $toolCallsSoFar[$index]['function']['arguments'] .= $toolCall->function->arguments;

                            // Check if tool call is complete
                            if ($this->isParsableJson($toolCallsSoFar[$index]['function']['arguments'])) {
                                $toolCallsSoFar[$index]['hasFinished'] = true;
                            }
                        }
                    }

                    $accumulatedToolCallsSoFar = $toolCallsSoFar === [] ? null : new ToolCallCollection(
                        collect($toolCallsSoFar)
                            ->map(function (array $toolCall): ToolCall {
                                try {
                                    $arguments = new JsonOutputParser()->parse($toolCall['function']['arguments']);
                                } catch (OutputParserException) {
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

                    // Update isActiveText flag after determining chunk type
                    if ($chunkType === ChunkType::TextStart) {
                        $isActiveText = true;
                    }

                    // This is the last content chunk if we have a finish reason
                    $isLastContentChunk = $usage !== null;

                    $chunkType = $isActiveText && $isLastContentChunk
                        ? ChunkType::TextEnd
                        : $chunkType;
                } elseif ($usage !== null) {
                    // This else case will always represent the end of the stream,
                    // since choices is empty and usage is present.

                    // We will also correct the end of the tool call if delta is currently set.
                    if ($chunkType === ChunkType::ToolInputDelta) {
                        $chunkType = ChunkType::ToolInputEnd;
                    }

                    // And the end of the text if delta is currently set.
                    if ($chunkType === ChunkType::TextDelta) {
                        $chunkType = ChunkType::TextEnd;
                    }
                }

                // Finalize text content if this is the end
                if ($usage !== null && $currentTextContent !== null) {
                    $contentSoFar[] = $currentTextContent;
                    $currentTextContent = null;
                }

                // Build current contentSoFar array including partial content being built
                // Clone TextContent to avoid mutating references in previous chunks
                $currentContentSoFar = [...$contentSoFar];

                if ($currentTextContent !== null) {
                    $currentContentSoFar[] = new TextContent($currentTextContent->text);
                }

                $chatGenerationChunk = new ChatGenerationChunk(
                    type: $chunkType,
                    id: $chunk->id,
                    message: new AssistantMessage(
                        content: $chunk->choices !== [] ? ($chunk->choices[0]->delta->content ?? null) : null,
                        toolCalls: $accumulatedToolCallsSoFar ?? null,
                        metadata: new ResponseMetadata(
                            id: $chunk->id,
                            model: $this->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $usage,
                        ),
                    ),
                    createdAt: DateTimeImmutable::createFromFormat('U', (string) $chunk->created),
                    finishReason: $usage !== null ? $finishReason : null,
                    usage: $usage,
                    contentSoFar: $currentContentSoFar,
                    isFinal: $usage !== null,
                    rawChunk: $this->includeRaw ? $chunk->toArray() : null,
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
     * Resolve the chunk type based on OpenAI streaming patterns.
     *
     * @param array<int, array{id: string, function: array{name: string, arguments: string}, hasFinished: bool}> $toolCallsSoFar
     */
    protected function resolveOpenAIChunkType(
        CreateStreamedResponseChoice $choice,
        ?FinishReason $finishReason,
        array $toolCallsSoFar,
        bool $isActiveText,
        ?Usage $usage,
    ): ChunkType {
        // Process tool calls
        foreach ($choice->delta->toolCalls as $toolCall) {
            $index = $toolCall->index ?? 0;

            // Tool call start: OpenAI returns all information except the arguments in the first chunk
            if (! isset($toolCallsSoFar[$index]) && ($toolCall->id !== null && $toolCall->function->name !== null)) {
                // Some providers return the full tool call in one chunk, so we need to check if it's parsable JSON.
                if ($this->isParsableJson($toolCall->function->arguments ?? '')) {
                    return ChunkType::ToolInputEnd;
                }

                return ChunkType::ToolInputStart;
            }

            // Existing tool call, check if it's finished
            if (isset($toolCallsSoFar[$index])) {
                $existingToolCall = $toolCallsSoFar[$index];

                // Skip if already finished
                if ($existingToolCall['hasFinished']) {
                    continue;
                }

                // If we have arguments in this delta
                if ($toolCall->function->arguments !== '') {
                    return ChunkType::ToolInputDelta;
                }
            }
        }

        // if ($choice->delta->reasoning !== null) {
        //     return ChunkType::ReasoningDelta;
        // }

        // Check if we have text content
        if ($choice->delta->content !== null) {
            // If text streaming hasn't started yet, this is text start
            if (! $isActiveText) {
                return ChunkType::TextStart;
            }

            // Otherwise it's a text delta
            return ChunkType::TextDelta;
        }

        if ($finishReason === FinishReason::ToolCalls && $usage !== null) {
            return ChunkType::ToolInputEnd;
        }

        // Default fallback - this handles empty deltas and other cases
        // If we have tool calls accumulated, empty delta is ToolInputDelta
        // Otherwise, it's TextDelta (for text responses)
        return $toolCallsSoFar !== [] ? ChunkType::ToolInputDelta : ChunkType::TextDelta;
    }

    /**
     * Check if a string is parseable JSON.
     */
    protected function isParsableJson(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        return json_validate($value);
    }
}
