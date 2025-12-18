<?php

declare(strict_types=1);

namespace Cortex\Prompts\Builders\Concerns;

use Closure;
use Cortex\Pipeline;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\LLM;
use Cortex\Contracts\Pipeable;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\JsonSchema\Contracts\JsonSchema;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\Prompts\Contracts\PromptTemplate;

/**
 * @mixin \Cortex\Prompts\Contracts\PromptBuilder
 */
trait BuildsPrompts
{
    /**
     * @var array<string, mixed>
     */
    protected array $initialVariables = [];

    protected ?PromptMetadata $metadata = null;

    protected ?ObjectSchema $inputSchema = null;

    protected bool $strict = true;

    /**
     * @param array<string, mixed> $initialVariables
     */
    public function initialVariables(array $initialVariables): self
    {
        $this->initialVariables = $initialVariables;

        return $this;
    }

    /**
     * Define the metadata for the prompt.
     *
     * @param array<string, mixed> $parameters
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     * @param array<string, mixed> $additional
     */
    public function metadata(
        LLM|string|null $provider = null,
        ?string $model = null,
        array $parameters = [],
        array $tools = [],
        StructuredOutputConfig|ObjectSchema|string|null $structuredOutput = null,
        StructuredOutputMode $structuredOutputMode = StructuredOutputMode::Auto,
        array $additional = [],
    ): self {
        return $this->setMetadata(new PromptMetadata(
            $provider,
            $model,
            $parameters,
            $tools,
            $structuredOutput,
            $structuredOutputMode,
            $additional,
        ));
    }

    /**
     * Set the metadata for the prompt.
     */
    public function setMetadata(PromptMetadata $metadata): self
    {
        $this->metadata = $metadata;

        return $this;
    }

    /**
     * Set the input schema for the prompt (will be enforced in strict mode).
     */
    public function inputSchema(ObjectSchema $inputSchema): self
    {
        $this->inputSchema = $inputSchema;

        return $this;
    }

    /**
     * Set the input schema properties for the prompt (will be enforced in strict mode).
     * All properties will be set as required and no additional properties will be allowed.
     */
    public function inputSchemaProperties(JsonSchema ...$properties): self
    {
        // Ensure all properties are required.
        $properties = array_map(
            fn(JsonSchema $property): JsonSchema => $property->required(),
            $properties,
        );

        return $this->inputSchema(
            Schema::object()->properties(...$properties),
        );
    }

    /**
     * Determine if the prompt should be strict (throw an exception if the input schema is not met).
     */
    public function strict(bool $strict = true): self
    {
        $this->strict = $strict;

        return $this;
    }

    /**
     * Convenience method to build and pipe the prompt template to an LLM.
     */
    public function llm(
        LLM|string|null $provider = null,
        Closure|string|null $model = null,
    ): Pipeline {
        return $this->build()->llm($provider, $model);
    }

    /**
     * Convenience method to build and pipe the prompt template to a given pipeable.
     */
    public function pipe(Pipeable|Closure $pipeable): Pipeline
    {
        return $this->build()->pipe($pipeable);
    }

    abstract public function build(): PromptTemplate&Pipeable;
}
