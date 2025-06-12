<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Data\ChatGenerationChunk;

readonly class ChatModelStream
{
    public function __construct(
        public ChatGenerationChunk $chunk,
    ) {}
}
