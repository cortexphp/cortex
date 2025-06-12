<?php

declare(strict_types=1);

namespace Cortex\Prompts\Builders;

use Cortex\Contracts\Pipeable;
use Cortex\Exceptions\PromptException;
use Cortex\Prompts\Contracts\PromptBuilder;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\Prompts\Templates\TextPromptTemplate;
use Cortex\Prompts\Builders\Concerns\BuildsPrompts;

class TextPromptBuilder implements PromptBuilder
{
    use BuildsPrompts;

    protected ?string $text = null;

    public function build(): PromptTemplate&Pipeable
    {
        if ($this->text === null) {
            throw new PromptException('Text is required.');
        }

        return new TextPromptTemplate(
            $this->text,
            $this->initialVariables,
            $this->metadata,
            $this->inputSchema,
            $this->strict,
        );
    }

    /**
     * Set the text for the prompt.
     */
    public function text(string $text): self
    {
        $this->text = $text;

        return $this;
    }

    /**
     * Convenience method to build and then format the prompt.
     *
     * @param array<string, mixed>|null $variables
     */
    public function format(?array $variables = null): string
    {
        return $this->build()->format($variables);
    }
}
