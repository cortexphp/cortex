<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Illuminate\Support\Js;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

class VercelDataStream implements StreamingProtocolDriver
{
    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result): void {
            foreach ($result as $chunk) {
                if (connection_aborted() !== 0) {
                    break;
                }

                $payload = Js::encode($this->mapChunkToPayload($chunk));

                echo 'data: ' . $payload;
                echo "\n\n";

                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            }

            echo '[DONE]';

            if (ob_get_level() > 0) {
                ob_flush();
            }

            flush();
        };
    }

    public function mapChunkToPayload(ChatGenerationChunk $chunk): array
    {
        $payload = [
            'type' => $this->mapChunkTypeToVercelType($chunk->type),
        ];

        // Add messageId for message start events (per Vercel protocol)
        if ($chunk->type === ChunkType::MessageStart) {
            $payload['messageId'] = $chunk->id;
        }

        // Add unique ID for text/reasoning blocks
        if (in_array($chunk->type, [
            ChunkType::TextStart,
            ChunkType::TextDelta,
            ChunkType::TextEnd,
            ChunkType::ReasoningStart,
            ChunkType::ReasoningDelta,
            ChunkType::ReasoningEnd,
        ], true)) {
            // Use message ID as the block identifier
            $payload['id'] = $chunk->message->metadata?->id ?? $chunk->id;
        }

        // Add delta content for incremental updates
        if (in_array($chunk->type, [ChunkType::TextDelta, ChunkType::ReasoningDelta], true)) {
            $payload['delta'] = $chunk->message->content;
        }

        // Add full message content for other types
        if (! isset($payload['delta']) && $chunk->message->content !== null) {
            $payload['content'] = $chunk->message->content;
        }

        // Add tool calls if present
        if ($chunk->message->toolCalls !== null && $chunk->message->toolCalls->isNotEmpty()) {
            $payload['toolCalls'] = $chunk->message->toolCalls->toArray();
        }

        // Add usage information if available
        if ($chunk->usage !== null) {
            $payload['usage'] = $chunk->usage->toArray();
        }

        // Add finish reason if final chunk
        if ($chunk->isFinal && $chunk->finishReason !== null) {
            $payload['finishReason'] = $chunk->finishReason->value;
        }

        return $payload;
    }

    protected function mapChunkTypeToVercelType(ChunkType $type): string
    {
        return match ($type) {
            ChunkType::MessageStart => 'start',
            ChunkType::MessageEnd => 'finish',

            ChunkType::TextStart => 'text-start',
            ChunkType::TextDelta => 'text-delta',
            ChunkType::TextEnd => 'text-end',

            ChunkType::ReasoningStart => 'reasoning-start',
            ChunkType::ReasoningDelta => 'reasoning-delta',
            ChunkType::ReasoningEnd => 'reasoning-end',

            ChunkType::SourceDocument => 'source-document',
            ChunkType::File => 'file',

            ChunkType::ToolInputStart => 'tool-input-start',
            ChunkType::ToolInputDelta => 'tool-input-delta',
            ChunkType::ToolInputEnd => 'tool-input-available',
            ChunkType::ToolOutputEnd => 'tool-output-available',

            ChunkType::StepStart => 'start-step',
            ChunkType::StepEnd => 'finish-step',

            ChunkType::Error => 'error',

            default => $type->value,
        };
    }
}
