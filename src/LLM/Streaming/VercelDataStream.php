<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Generator;
use ArrayObject;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

class VercelDataStream implements StreamingProtocolDriver
{
    protected ?string $currentMessageId = null;

    protected ?string $finishReason = null;

    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result): Generator {
            foreach ($result->withoutEmptyDeltas() as $chunk) {
                if (connection_aborted() !== 0) {
                    break;
                }

                $event = $this->mapChunkToEvent($chunk);

                if ($event !== null) {
                    yield 'data: ' . json_encode($event, JSON_THROW_ON_ERROR) . "\n\n";
                }
            }

            yield 'data: [DONE]' . "\n\n";
        };
    }

    public function headers(): array
    {
        return [
            'x-vercel-ai-ui-message-stream' => 'v1',
        ];
    }

    /**
     * Map a ChatGenerationChunk to an AG-UI event.
     */
    protected function mapChunkToEvent(ChatGenerationChunk $chunk): ?array
    {
        $this->currentMessageId = $chunk->message->metadata?->id ?? $chunk->id ?? '';

        if ($chunk->finishReason !== null) {
            $this->finishReason = $this->mapFinishReason($chunk->finishReason);
        }

        return match ($chunk->type) {
            ChunkType::RunStart => [
                'type' => 'start',
            ],

            ChunkType::RunEnd => array_filter([
                'type' => 'finish',
                'finishReason' => $this->finishReason,
            ]),

            ChunkType::StepStart => [
                'type' => 'start-step',
            ],

            ChunkType::StepEnd => [
                'type' => 'finish-step',
            ],

            ChunkType::TextStart => [
                'type' => 'text-start',
                'id' => $this->currentMessageId,
            ],

            ChunkType::TextDelta => [
                'type' => 'text-delta',
                'id' => $this->currentMessageId,
                'delta' => $chunk->message->text(),
            ],

            ChunkType::TextEnd => [
                'type' => 'text-end',
                'id' => $this->currentMessageId,
            ],

            ChunkType::ReasoningStart => [
                'type' => 'reasoning-start',
                'id' => $this->currentMessageId,
            ],

            ChunkType::ReasoningDelta => [
                'type' => 'reasoning-delta',
                'id' => $this->currentMessageId,
                'delta' => $chunk->message->reasoning(),
            ],

            ChunkType::ReasoningEnd => [
                'type' => 'reasoning-end',
                'id' => $this->currentMessageId,
            ],

            ChunkType::ToolInputStart => [
                'type' => 'tool-input-start',
                'toolCallId' => $chunk->message->toolCalls->first()?->id,
                'toolName' => $chunk->message->toolCalls->first()?->function->name,
            ],

            ChunkType::ToolInputDelta => [
                'type' => 'tool-input-delta',
                'toolCallId' => $chunk->message->toolCalls->first()?->id,
                'inputTextDelta' => $chunk->message->toolCalls->first()?->function->delta ?? '',
            ],

            ChunkType::ToolInputEnd => [
                'type' => 'tool-input-available',
                'toolCallId' => $chunk->message->toolCalls->first()?->id,
                'toolName' => $chunk->message->toolCalls->first()?->function->name,
                'input' => new ArrayObject($chunk->message->toolCalls->first()?->function->arguments ?? []),
            ],

            ChunkType::ToolOutputEnd => [
                'type' => 'tool-output-available',
                'toolCallId' => $chunk->message->id,
                'output' => $chunk->message->text() ?? '',
            ],

            ChunkType::Error => [
                'type' => 'error',
                'errorText' => $chunk->exception?->getMessage() ?? 'An error occurred',
            ],

            default => null,
        };
    }

    protected function mapFinishReason(FinishReason $finishReason): string
    {
        return match ($finishReason) {
            FinishReason::ToolCalls => 'tool-calls',
            default => $finishReason->value,
        };
    }
}
