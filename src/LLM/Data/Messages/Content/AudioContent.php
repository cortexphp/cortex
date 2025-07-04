<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Override;
use Cortex\Support\Utils;

readonly class AudioContent extends AbstractContent
{
    /**
     * @var array<array-key, string>
     */
    protected array $variables;

    public function __construct(
        public string $base64Data,
        public string $format,
    ) {
        $this->variables = Utils::findVariables($this->base64Data);
    }

    #[Override]
    public function variables(): array
    {
        return $this->variables;
    }

    #[Override]
    public function replaceVariables(array $variables): self
    {
        return new self(
            Utils::replaceVariables($this->base64Data, $variables),
            $this->format,
        );
    }
}
