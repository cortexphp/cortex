<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Override;

final class TextContent extends AbstractContent
{
    public function __construct(
        public ?string $text = null,
    ) {}

    #[Override]
    public function variables(): array
    {
        return $this->getCompiler()->variables($this->text ?? '');
    }

    #[Override]
    public function replaceVariables(array $variables): static
    {
        if ($this->text === null) {
            return $this;
        }

        return new self($this->getCompiler()->compile($this->text, $variables));
    }

    public function append(string $text): self
    {
        if ($this->text === null) {
            return new self($text);
        }

        $this->text .= $text;

        return $this;
    }
}
