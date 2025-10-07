<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Illuminate\Support\Js;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Contracts\StreamingProtocol;

/**
 * AG-UI (Agent User Interaction Protocol) streaming implementation.
 *
 * @see https://docs.ag-ui.com/concepts/events.md
 */
class AgUiDataStream implements StreamingProtocol
{
    private bool $messageStarted = false;

    private bool $runStarted = false;

    private ?string $currentMessageId = null;

    private ?string $runId = null;

    private ?string $threadId = null;

    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result): void {
            foreach ($result as $chunk) {
                if (connection_aborted() !== 0) {
                    break;
                }

                $events = $this->mapChunkToEvents($chunk);

                foreach ($events as $event) {
                    $payload = Js::encode($event);

                    echo 'event: message' . "\n";
                    echo 'data: ' . $payload . "\n\n";

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                }
            }

            // Send final events if needed
            if ($this->messageStarted) {
                $this->sendEvent([
                    'type' => 'TextMessageEnd',
                    'messageId' => $this->currentMessageId,
                    'timestamp' => now()->toIso8601String(),
                ]);
            }

            if ($this->runStarted) {
                $this->sendEvent([
                    'type' => 'RunFinished',
                    'runId' => $this->runId,
                    'threadId' => $this->threadId,
                    'timestamp' => now()->toIso8601String(),
                ]);
            }

            if (ob_get_level() > 0) {
                ob_flush();
            }

            flush();
        };
    }

    public function mapChunkToPayload(ChatGenerationChunk $chunk): array
    {
        // For compatibility with the interface, return the first event
        $events = $this->mapChunkToEvents($chunk);

        return $events[0] ?? [];
    }

    /**
     * Map a ChatGenerationChunk to one or more AG-UI events.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapChunkToEvents(ChatGenerationChunk $chunk): array
    {
        $events = [];
        $timestamp = $chunk->createdAt->format('c');

        // Handle lifecycle events
        if ($chunk->type === ChunkType::MessageStart) {
            // Start run if not started
            if (! $this->runStarted) {
                // Use chunk ID as basis for run and thread IDs
                $this->runId = 'run_' . $chunk->id;
                $this->threadId = 'thread_' . $chunk->id;

                $events[] = [
                    'type' => 'RunStarted',
                    'runId' => $this->runId,
                    'threadId' => $this->threadId,
                    'timestamp' => $timestamp,
                ];
                $this->runStarted = true;
            }

            // Start text message
            $this->currentMessageId = $chunk->message->metadata?->id ?? $chunk->id;
            $events[] = [
                'type' => 'TextMessageStart',
                'messageId' => $this->currentMessageId,
                'role' => 'assistant',
                'timestamp' => $timestamp,
            ];
            $this->messageStarted = true;
        }

        // Handle text content
        if ($chunk->type === ChunkType::TextDelta && $chunk->message->content !== null && $chunk->message->content !== '') {
            $events[] = [
                'type' => 'TextMessageContent',
                'messageId' => $this->currentMessageId ?? ($chunk->message->metadata?->id ?? $chunk->id),
                'delta' => $chunk->message->content,
                'timestamp' => $timestamp,
            ];
        }

        // Handle text end
        if ($chunk->type === ChunkType::TextEnd) {
            $events[] = [
                'type' => 'TextMessageEnd',
                'messageId' => $this->currentMessageId ?? ($chunk->message->metadata?->id ?? $chunk->id),
                'timestamp' => $timestamp,
            ];
            $this->messageStarted = false;
        }

        // Handle reasoning content (using draft reasoning events)
        if ($chunk->type === ChunkType::ReasoningStart) {
            $reasoningId = $chunk->message->metadata?->id ?? $chunk->id;
            $events[] = [
                'type' => 'ReasoningStart',
                'messageId' => $reasoningId,
                'timestamp' => $timestamp,
            ];
        }

        if ($chunk->type === ChunkType::ReasoningDelta && $chunk->message->content !== null && $chunk->message->content !== '') {
            $events[] = [
                'type' => 'ReasoningMessageContent',
                'messageId' => $chunk->message->metadata?->id ?? $chunk->id,
                'delta' => $chunk->message->content,
                'timestamp' => $timestamp,
            ];
        }

        if ($chunk->type === ChunkType::ReasoningEnd) {
            $events[] = [
                'type' => 'ReasoningEnd',
                'messageId' => $chunk->message->metadata?->id ?? $chunk->id,
                'timestamp' => $timestamp,
            ];
        }

        // Handle tool calls
        if ($chunk->type === ChunkType::ToolInputStart && $chunk->message->toolCalls !== null) {
            foreach ($chunk->message->toolCalls as $toolCall) {
                $events[] = [
                    'type' => 'ToolCallStart',
                    'toolCallId' => $toolCall->id,
                    'toolName' => $toolCall->function->name,
                    'timestamp' => $timestamp,
                ];
            }
        }

        if ($chunk->type === ChunkType::ToolInputDelta && $chunk->message->toolCalls !== null) {
            foreach ($chunk->message->toolCalls as $toolCall) {
                $events[] = [
                    'type' => 'ToolCallContent',
                    'toolCallId' => $toolCall->id,
                    'delta' => json_encode($toolCall->function->arguments),
                    'timestamp' => $timestamp,
                ];
            }
        }

        if ($chunk->type === ChunkType::ToolInputEnd && $chunk->message->toolCalls !== null) {
            foreach ($chunk->message->toolCalls as $toolCall) {
                $events[] = [
                    'type' => 'ToolCallEnd',
                    'toolCallId' => $toolCall->id,
                    'timestamp' => $timestamp,
                ];
            }
        }

        // Handle tool output
        if ($chunk->type === ChunkType::ToolOutputEnd && $chunk->message->toolCalls !== null) {
            foreach ($chunk->message->toolCalls as $toolCall) {
                $events[] = [
                    'type' => 'ToolCallResult',
                    'toolCallId' => $toolCall->id,
                    'result' => $toolCall->result ?? null,
                    'timestamp' => $timestamp,
                ];
            }
        }

        // Handle step events
        if ($chunk->type === ChunkType::StepStart) {
            $events[] = [
                'type' => 'StepStarted',
                'stepName' => 'step_' . $chunk->index,
                'timestamp' => $timestamp,
            ];
        }

        if ($chunk->type === ChunkType::StepEnd) {
            $events[] = [
                'type' => 'StepFinished',
                'stepName' => 'step_' . $chunk->index,
                'timestamp' => $timestamp,
            ];
        }

        // Handle errors
        if ($chunk->type === ChunkType::Error) {
            $events[] = [
                'type' => 'RunError',
                'message' => $chunk->message->content ?? 'An error occurred',
                'timestamp' => $timestamp,
            ];
            $this->runStarted = false;
            $this->messageStarted = false;
        }

        // Handle final chunk
        if ($chunk->isFinal && $chunk->type === ChunkType::MessageEnd) {
            // End message if it was started
            if ($this->messageStarted) {
                $events[] = [
                    'type' => 'TextMessageEnd',
                    'messageId' => $this->currentMessageId ?? ($chunk->message->metadata?->id ?? $chunk->id),
                    'timestamp' => $timestamp,
                ];
                $this->messageStarted = false;
            }

            // End run
            if ($this->runStarted) {
                $event = [
                    'type' => 'RunFinished',
                    'runId' => $this->runId,
                    'threadId' => $this->threadId,
                    'timestamp' => $timestamp,
                ];

                // Add usage as result if available
                if ($chunk->usage !== null) {
                    $event['result'] = [
                        'usage' => $chunk->usage->toArray(),
                    ];
                }

                $events[] = $event;
                $this->runStarted = false;
            }
        }

        return $events;
    }

    /**
     * Send a single event to the output stream.
     *
     * @param  array<string, mixed>  $event
     */
    protected function sendEvent(array $event): void
    {
        $payload = Js::encode($event);

        echo 'event: message' . "\n";
        echo 'data: ' . $payload . "\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}

