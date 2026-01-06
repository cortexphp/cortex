<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

/**
 * Vercel AI SDK Text Stream implementation.
 *
 * This is the simplest streaming format - plain text chunks streamed directly
 * without any JSON encoding or event structure. Similar to Vercel's
 * toTextStreamResponse() method.
 *
 * @see https://sdk.vercel.ai/docs/ai-sdk-core/generating-text
 */
class VercelTextStream implements StreamingProtocolDriver
{
    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result): void {
            foreach ($result as $chunk) {
                if (connection_aborted() !== 0) {
                    break;
                }

                // Only output text content, ignore metadata and other chunk types
                if ($this->shouldOutputChunk($chunk) && $chunk->message->content !== null && $chunk->message->content !== '') {
                    echo $chunk->message->content;

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                }
            }
        };
    }

    public function mapChunkToPayload(ChatGenerationChunk $chunk): array
    {
        // For text stream, we don't use JSON payloads
        // Return minimal structure for interface compatibility
        return [
            'content' => $chunk->message->content ?? '',
        ];
    }

    /**
     * Determine if this chunk should be output to the stream.
     * Only text and reasoning deltas are output.
     */
    protected function shouldOutputChunk(ChatGenerationChunk $chunk): bool
    {
        return in_array($chunk->type, [
            ChunkType::TextDelta,
            ChunkType::ReasoningDelta,
        ], true);
    }
}
