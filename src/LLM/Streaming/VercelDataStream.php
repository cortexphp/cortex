<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Illuminate\Support\Js;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;

class VercelDataStream
{
    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result) {
            foreach ($result as $chunk) {
                if (connection_aborted()) {
                    break;
                }

                $payload = Js::encode($this->mapChunkToPayload($chunk));

                echo 'data: '.$payload;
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

    protected function mapChunkToPayload(ChatGenerationChunk $chunk): array
    {
        return [
            'raw_type' => $chunk->type->value,
            'type' => $this->mapChunkTypeToVercelType($chunk->type),
        ];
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

            default => $type,
        };
    }
}
