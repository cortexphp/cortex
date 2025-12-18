<?php

declare(strict_types=1);

namespace Cortex\Prompts\Templates;

use Closure;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\JsonSchema\Schema;
use Cortex\Contracts\Pipeable;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Exceptions\PromptException;
use Cortex\JsonSchema\Enums\SchemaType;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\Exceptions\PipelineException;
use Cortex\JsonSchema\Types\UnionSchema;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\Prompts\Compilers\TextCompiler;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\Prompts\Contracts\PromptCompiler;
use Cortex\Prompts\Contracts\PromptTemplate;

abstract class AbstractPromptTemplate implements PromptTemplate, Pipeable
{
    use CanPipe;

    public ?PromptMetadata $metadata = null;

    public ?PromptCompiler $compiler = null;

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $variables = $this->variables();

        // If there is only one variable, and the input is a string,
        // we can assume the user is passing the value directly.
        if (is_string($payload) && $variables->containsOneItem()) {
            return $next($this->format([
                $variables->first() => $payload,
            ]), $config);
        }

        if (! is_array($payload) && $payload !== null) {
            throw new PipelineException('A prompt template must be passed null or an array of variables.');
        }

        return $next($this->format($payload), $config);
    }

    /**
     * Get the default input schema for the prompt template.
     */
    public function defaultInputSchema(): ObjectSchema
    {
        $properties = $this->variables()
            ->map(fn(string $variable): UnionSchema => Schema::union([
                SchemaType::String,
                SchemaType::Number,
                SchemaType::Boolean,
                SchemaType::Integer,
            ], $variable)->required())
            ->values()
            ->toArray();

        return Schema::object()->properties(...$properties);
    }

    /**
     * Convenience method to pipe the prompt template to an LLM.
     */
    public function llm(
        LLMContract|string|null $provider = null,
        Closure|string|null $model = null,
    ): Pipeline {
        if ($provider === null && $this->metadata === null) {
            throw new PromptException('No LLM provider or metadata provided.');
        }

        if ($provider instanceof LLMContract) {
            $llm = $provider;
        } elseif ($provider === null) {
            if (is_string($this->metadata?->provider)) {
                $llm = LLM::provider($this->metadata->provider);
            } else {
                $llm = $this->metadata->provider;
            }
        } else {
            $llm = LLM::provider($provider);
        }

        if (is_string($model)) {
            $llm->withModel($model);
        } elseif ($model instanceof Closure) {
            /** @var \Cortex\LLM\Contracts\LLM $llm */
            $llm = $model($llm);
        } elseif ($this->metadata?->model !== null) {
            $llm->withModel($this->metadata->model);
        }

        if (is_array($this->metadata?->parameters) && $this->metadata->parameters !== []) {
            $llm->withParameters($this->metadata->parameters);
        }

        if (is_array($this->metadata?->tools) && $this->metadata->tools !== []) {
            $llm->withTools($this->metadata->tools);
        }

        if ($this->metadata?->structuredOutput !== null) {
            if ($this->metadata->structuredOutput instanceof StructuredOutputConfig) {
                $llm->withStructuredOutput(
                    $this->metadata->structuredOutput->schema,
                    $this->metadata->structuredOutput->name,
                    $this->metadata->structuredOutput->description,
                    $this->metadata->structuredOutput->strict,
                    $this->metadata->structuredOutputMode,
                );
            } else {
                $llm->withStructuredOutput(
                    output: $this->metadata->structuredOutput,
                    outputMode: $this->metadata->structuredOutputMode,
                );
            }
        }

        return $this->pipe($llm);
    }

    public function withCompiler(PromptCompiler $compiler): self
    {
        $this->compiler = $compiler;

        return $this;
    }

    public function getCompiler(): PromptCompiler
    {
        return $this->compiler ?? self::defaultCompiler();
    }

    public static function defaultCompiler(): PromptCompiler
    {
        return new TextCompiler();
    }
}
