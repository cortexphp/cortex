<?php

declare(strict_types=1);

namespace Cortex\Prompts\Templates;

use Illuminate\Support\Collection;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;

class TextPromptTemplate extends AbstractPromptTemplate
{
    /**
     * @param array<string, mixed> $initialVariables
     */
    public function __construct(
        public string $text,
        public array $initialVariables = [],
        public ?PromptMetadata $metadata = null,
        public ?ObjectSchema $inputSchema = null,
        public bool $strict = true,
    ) {
        $this->inputSchema ??= $this->defaultInputSchema();
    }

    public function format(?array $variables = null): string
    {
        $variables = array_merge($this->initialVariables, $variables ?? []);

        if ($this->strict) {
            $this->inputSchema->validate($variables);
        }

        return $this->getCompiler()->compile($this->text, $variables);
    }

    public function variables(): Collection
    {
        return collect($this->getCompiler()->variables($this->text))
            ->merge(array_keys($this->initialVariables))
            ->unique();
    }

    public function getInputSchema(): ObjectSchema
    {
        return $this->inputSchema ?? $this->defaultInputSchema();
    }
}
