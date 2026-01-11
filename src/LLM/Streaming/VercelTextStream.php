<?php

declare(strict_types=1);

namespace Cortex\LLM\Streaming;

use Closure;
use Generator;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

class VercelTextStream implements StreamingProtocolDriver
{
    public function streamResponse(ChatStreamResult $result): Closure
    {
        return function () use ($result): Generator {
            foreach ($result->text()->withoutEmptyDeltas() as $chunk) {
                if (connection_aborted() !== 0) {
                    break;
                }

                yield $chunk->text();
            }
        };
    }

    public function headers(): array
    {
        return [];
    }
}
