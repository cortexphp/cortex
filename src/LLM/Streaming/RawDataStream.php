<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Generator;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

class RawDataStream implements StreamingProtocolDriver
{
    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result): Generator {
            foreach ($result->withoutEmptyDeltas() as $chunk) {
                if (connection_aborted() !== 0) {
                    break;
                }

                $event = $this->mapChunkToEvent($chunk);

                yield 'data: ' . json_encode($event, JSON_THROW_ON_ERROR) . "\n\n";
            }

            yield 'data: [DONE]' . "\n\n";
        };
    }

    public function headers(): array
    {
        return [];
    }

    public function mapChunkToEvent(ChatGenerationChunk $chunk): array
    {
        $event = [
            'type' => $chunk->type->value,
        ];

        if ($chunk->id !== null) {
            $event['id'] = $chunk->id ?? $chunk->message->id;
        }

        if ($chunk->message->content() !== null) {
            $event['content'] = $chunk->message->content();
        }

        if ($chunk->message->toolCalls !== null) {
            $event['tool_calls'] = $chunk->message->toolCalls->toArray();
        }

        return $event;
    }
}
