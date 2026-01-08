<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

final class ReasoningContent extends AbstractContent
{
    public function __construct(
        public string $reasoning,
        public array $metadata = [],
    ) {}

    public function append(string $reasoning): self
    {
        $this->reasoning .= $reasoning;

        return $this;
    }
}
