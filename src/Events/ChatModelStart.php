<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Data\Messages\MessageCollection;

readonly class ChatModelStart
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public MessageCollection $messages,
        public array $parameters = [],
    ) {}
}
