<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ChatGenerationChunk;

readonly class ChatModelEnd
{
    public function __construct(
        public ChatResult|ChatGenerationChunk $result,
    ) {}
}
