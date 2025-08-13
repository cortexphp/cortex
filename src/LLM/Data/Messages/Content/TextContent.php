<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Override;
use Cortex\Support\Utils;

readonly class TextContent extends AbstractContent
{
    public function __construct(
        public ?string $text = null,
    ) {}

    #[Override]
    public function variables(): array
    {
        return Utils::findVariables($this->text ?? '');
    }

    #[Override]
    public function replaceVariables(array $variables): self
    {
        return new self(Utils::replaceVariables($this->text ?? '', $variables));
    }
}
