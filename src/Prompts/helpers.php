<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Cortex\JsonSchema\Schema;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\StructuredOutputConfig;

/**
 * Helper function to set the LLM provider and model for Blade prompts.
 * This is separate from the global llm() helper in Cortex\Support.
 *
 * @param array<string, mixed>|null $parameters
 */
function llm(string $provider, ?string $model = null, ?array $parameters = null): void
{
    BladePromptContext::setLLM($provider, $model);

    if ($parameters !== null) {
        BladePromptContext::setParameters($parameters);
    }
}

/**
 * Helper function to set LLM parameters for Blade prompts.
 *
 * @param array<string, mixed> $params
 */
function parameters(array $params): void
{
    BladePromptContext::setParameters($params);
}

/**
 * Helper function to set input schema for Blade prompts.
 *
 * @param array<int, \Cortex\JsonSchema\Contracts\JsonSchema>|ObjectSchema $schema
 */
function inputSchema(array|ObjectSchema $schema): void
{
    if (is_array($schema)) {
        $schema = Schema::object()->properties(...$schema);
    }

    BladePromptContext::setInputSchema($schema);
}

/**
 * Helper function to set tools for Blade prompts.
 *
 * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
 */
function tools(array $tools): void
{
    BladePromptContext::setTools($tools);
}

/**
 * Helper function to set structured output for Blade prompts.
 *
 * @param array<int, \Cortex\JsonSchema\Contracts\JsonSchema>|StructuredOutputConfig|ObjectSchema|string $output
 */
function structuredOutput(
    array|StructuredOutputConfig|ObjectSchema|string $output,
    ?string $name = null,
    ?string $description = null,
    bool $strict = true,
    StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
): void {
    if (is_array($output)) {
        $output = Schema::object()->properties(...$output);
    }

    BladePromptContext::setStructuredOutput($output, $name, $description, $strict, $outputMode);
}
