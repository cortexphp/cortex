<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Events\Contracts\ChatModelEvent;

readonly class ChatModelStreamEnd implements ChatModelEvent
{
    public function __construct(
        public LLM $llm,
        public ChatGenerationChunk $chunk,
    ) {}
}
