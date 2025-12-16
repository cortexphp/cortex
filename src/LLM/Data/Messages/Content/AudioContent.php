<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Override;

final class AudioContent extends AbstractContent
{
    /**
     * @var array<array-key, string>
     */
    protected array $variables;

    public function __construct(
        public string $base64Data,
        public string $format,
    ) {
        $this->variables = $this->getCompiler()->variables($this->base64Data);
    }

    #[Override]
    public function variables(): array
    {
        return $this->variables;
    }

    #[Override]
    public function replaceVariables(array $variables): static
    {
        return new static(
            $this->getCompiler()->compile($this->base64Data, $variables),
            $this->format,
        );
    }
}
