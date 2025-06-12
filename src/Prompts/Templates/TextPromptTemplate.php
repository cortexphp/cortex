<?php

declare(strict_types=1);

namespace Cortex\Prompts\Templates;

use Cortex\Support\Utils;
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
    ) {}

    public function format(?array $variables = null): string
    {
        $variables = array_merge($this->initialVariables, $variables ?? []);

        if ($this->strict) {
            $inputSchema = $this->inputSchema ?? $this->defaultInputSchema();
            $inputSchema->validate($variables);
        }

        return Utils::replaceVariables($this->text, $variables);
    }

    public function variables(): Collection
    {
        return collect(Utils::findVariables($this->text))
            ->merge(array_keys($this->initialVariables))
            ->unique();
    }
}
