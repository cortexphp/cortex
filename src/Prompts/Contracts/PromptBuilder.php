<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

use Closure;
use Cortex\Pipeline;
use Cortex\LLM\Contracts\LLM;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\Tasks\Enums\StructuredOutputMode;

interface PromptBuilder
{
    /**
     * Build the prompt template.
     */
    public function build(): PromptTemplate;

    /**
     * Convenience method to build and pipe the prompt template to an LLM.
     */
    public function llm(LLM|string|null $provider = null, Closure|string|null $model = null): Pipeline;

    /**
     * @param array<string, mixed> $parameters
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     * @param array<string, mixed> $additional
     */
    public function metadata(
        ?string $provider = null,
        ?string $model = null,
        array $parameters = [],
        array $tools = [],
        StructuredOutputConfig|ObjectSchema|string|null $structuredOutput = null,
        StructuredOutputMode $structuredOutputMode = StructuredOutputMode::Auto,
        array $additional = [],
    ): self;
}
