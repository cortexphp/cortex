<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages;

readonly class MessagePlaceholder
{
    public function __construct(
        public string $name,
    ) {}
}
