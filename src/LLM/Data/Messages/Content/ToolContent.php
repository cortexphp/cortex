<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

/**
 * Mainly used for Anthropic chat.
 */
readonly class ToolContent extends AbstractContent
{
    public function __construct(
        public string $id,
        public string $content,
    ) {}
}
