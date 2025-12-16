<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Override;
use Stringable;
use Cortex\Support\DataUrl;
use Cortex\LLM\Data\Messages\Concerns\InteractsWithFiles;

final class ImageContent extends AbstractContent implements Stringable
{
    use InteractsWithFiles;

    /**
     * @var array<array-key, string>
     */
    protected array $variables;

    public string $url;

    public function __construct(
        DataUrl|string $url,
        public ?string $mimeType = null,
    ) {
        $this->url = $url instanceof DataUrl ? $url->toString() : $url;
        $this->variables = $this->getCompiler()->variables($this->url);
    }

    #[Override]
    public function variables(): array
    {
        return $this->variables;
    }

    #[Override]
    public function replaceVariables(array $variables): static
    {
        return new static($this->getCompiler()->compile($this->url, $variables), $this->mimeType);
    }
}
