<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

final class ReasoningContent extends AbstractContent
{
    /**
     * @param array<string, mixed> $metadata
     */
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
