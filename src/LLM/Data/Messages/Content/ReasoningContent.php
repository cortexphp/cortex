<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

readonly class ReasoningContent extends AbstractContent
{
    public function __construct(
        public string $signature,
        public string $reasoning,
    ) {}
}
