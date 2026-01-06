<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Illuminate\Support\Js;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

class DefaultDataStream implements StreamingProtocolDriver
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
        return [
            'id' => $chunk->id,
            'type' => $chunk->type->value,
            'content' => $chunk->message->content,
            'finish_reason' => $chunk->finishReason?->value,
            'created_at' => $chunk->createdAt->getTimestamp(),
        ];
    }
}
