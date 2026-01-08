<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Illuminate\Support\Js;
use Cortex\AGUI\Events\Custom;
use Cortex\LLM\Enums\ChunkType;
use Cortex\AGUI\Events\RunError;
use Cortex\LLM\Enums\MessageRole;
use Cortex\AGUI\Events\RunStarted;
use Cortex\AGUI\Events\RunFinished;
use Cortex\AGUI\Events\StepStarted;
use Cortex\AGUI\Events\ToolCallEnd;
use Cortex\AGUI\Events\ReasoningEnd;
use Cortex\AGUI\Events\StepFinished;
use Cortex\AGUI\Events\ToolCallArgs;
use Cortex\AGUI\Events\ToolCallStart;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\AGUI\Events\ReasoningStart;
use Cortex\AGUI\Events\TextMessageEnd;
use Cortex\AGUI\Events\ToolCallResult;
use Cortex\AGUI\Events\TextMessageStart;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\AGUI\Events\TextMessageContent;
use Cortex\AGUI\Events\ReasoningMessageEnd;
use Cortex\AGUI\Contracts\Event as AgUiEvent;
use Cortex\AGUI\Events\ReasoningMessageStart;
use Cortex\AGUI\Events\ReasoningMessageContent;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

/**
 * AG-UI (Agent User Interaction Protocol) streaming implementation.
 *
 * @see https://docs.ag-ui.com/concepts/events.md
 */
class AgUiDataStream implements StreamingProtocolDriver
{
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

                $event = $this->mapChunkToEvent($chunk);

                if ($event === null) {
                    continue;
                }

                // $timestamp = DateTimeImmutable::createFromInterface($chunk->createdAt);

                if (is_array($event)) {
                    foreach ($event as $e) {
                        $this->sendEvent(
                            $e->withRawEvent($chunk->toArray()),
                        );
                    }
                } else {
                    $this->sendEvent(
                        $event->withRawEvent($chunk->toArray()),
                    );
                }
            }

            if (ob_get_level() > 0) {
                ob_flush();
            }

            flush();
        };
    }

    public function headers(): array
    {
        return [];
    }

    /**
     * Map a ChatGenerationChunk to an AG-UI event.
     */
    protected function mapChunkToEvent(ChatGenerationChunk $chunk): AgUiEvent|array|null
    {
        $this->currentMessageId = $chunk->message->metadata?->id ?? $chunk->id ?? '';

        return match ($chunk->type) {
            ChunkType::RunStart => new RunStarted(
                threadId: $this->threadId = $chunk->metadata['thread_id'],
                runId: $this->runId = $chunk->metadata['run_id'],
            ),

            ChunkType::RunEnd => new RunFinished(
                threadId: $this->threadId,
                runId: $this->runId,
            ),

            ChunkType::TextStart => new TextMessageStart(
                messageId: $this->currentMessageId = $chunk->message->metadata?->id ?? $chunk->id ?? '',
            ),

            ChunkType::TextDelta => ! empty($chunk->message->text())
                ? new TextMessageContent(
                    messageId: $this->currentMessageId,
                    delta: $chunk->message->text(),
                )
                : null,

            ChunkType::TextEnd => new TextMessageEnd(
                messageId: $this->currentMessageId,
            ),

            ChunkType::ReasoningStart => [
                new ReasoningStart(
                    messageId: $this->currentMessageId,
                ),
                new ReasoningMessageStart(
                    messageId: $this->currentMessageId,
                ),
            ],

            ChunkType::ReasoningDelta => ! empty($chunk->message->reasoning())
                ? new ReasoningMessageContent(
                    messageId: $this->currentMessageId,
                    delta: $chunk->message->reasoning(),
                )
                : null,

            ChunkType::ReasoningEnd => [
                new ReasoningMessageEnd(
                    messageId: $this->currentMessageId,
                ),
                new ReasoningEnd(
                    messageId: $this->currentMessageId,
                ),
            ],

            ChunkType::ToolInputStart => $chunk->message->toolCalls !== null
                ? new ToolCallStart(
                    toolCallId: $chunk->message->toolCalls->first()->id,
                    toolCallName: $chunk->message->toolCalls->first()->function->name,
                    parentMessageId: $this->currentMessageId,
                )
                : null,

            ChunkType::ToolInputDelta => $chunk->message->toolCalls !== null
                ? new ToolCallArgs(
                    toolCallId: $chunk->message->toolCalls->first()->id,
                    delta: json_encode($chunk->message->toolCalls->first()->function->arguments),
                )
                : null,

            ChunkType::ToolInputEnd => $chunk->message->toolCalls !== null
                ? new ToolCallEnd(
                    toolCallId: $chunk->message->toolCalls->first()->id,
                )
                : null,

            ChunkType::ToolOutputEnd => $chunk->message->role === MessageRole::Tool
                ? new ToolCallResult(
                    messageId: $this->currentMessageId,
                    toolCallId: $chunk->message->id,
                    content: $chunk->message->text() ?? '',
                )
                : null,

            ChunkType::StepStart => new StepStarted(
                stepName: 'step_' . ($chunk->id ?? ''),
            ),

            ChunkType::StepEnd => new StepFinished(
                stepName: 'step_' . ($chunk->id ?? ''),
            ),

            ChunkType::Error => new RunError(
                message: $chunk->exception?->getMessage() ?? 'An error occurred',
            ),

            default => new Custom(
                name: $chunk->type->value,
            ),
        };
    }

    /**
     * Send a single event to the output stream.
     */
    protected function sendEvent(AgUiEvent $event): void
    {
        $payload = Js::encode($event->toArray());

        echo 'event: message' . "\n";
        echo 'data: ' . $payload . "\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
