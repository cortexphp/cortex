<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

use Closure;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;

interface StreamingProtocol
{
    public function streamResponse(ChatStreamResult $result): Closure;

    public function mapChunkToPayload(ChatGenerationChunk $chunk): array;
}
