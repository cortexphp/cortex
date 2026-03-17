<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

use Closure;
use Cortex\Contracts\Pipeable;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\LLM\Data\ToolConfig;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\ModelInfo\Data\ModelInfo;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\ModelInfo\Enums\ModelProvider;

interface LLM extends Pipeable
{
    /**
     * Invoke the LLM with the given messages.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Contracts\Message|array<int, \Cortex\LLM\Contracts\Message>|string $messages
     * @param array<string, mixed> $additionalParameters
     *
     * @return \Cortex\LLM\Data\ChatResult|\Cortex\LLM\Data\ChatStreamResult<\Cortex\LLM\Data\ChatGenerationChunk>
     */
    public function invoke(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatResult|ChatStreamResult;

    /**
     * Convenience method to stream the LLM response.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Contracts\Message|array<int, \Cortex\LLM\Contracts\Message>|string $messages
     * @param array<string, mixed> $additionalParameters
     *
     * @return \Cortex\LLM\Data\ChatStreamResult<\Cortex\LLM\Data\ChatGenerationChunk>
     */
    public function stream(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatStreamResult;

    /**
     * Specify the tools to use for the LLM.
     *
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     */
    public function withTools(array $tools, ToolChoice|string $toolChoice = ToolChoice::Auto): static;

    /**
     * Add a tool to the LLM.
     */
    public function addTool(Tool|Closure|string $tool, ToolChoice|string $toolChoice = ToolChoice::Auto): static;

    /**
     * Specify the structured output that the LLM should adhere to.
     *
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema $output
     */
    public function withStructuredOutput(
        ObjectSchema|string $output,
        ?string $name = null,
        ?string $description = null,
        bool $strict = true,
        StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
    ): static;

    /**
     * Specify that the LLM should output in JSON format.
     */
    public function forceJsonOutput(): static;

    /**
     * Determine if the LLM supports a specific feature.
     */
    public function supportsFeature(ModelFeature $feature): bool;

    /**
     * Specify the model to use for the LLM.
     */
    public function withModel(string $model): static;

    /**
     * Specify the temperature to use for the LLM.
     */
    public function withTemperature(float $temperature): static;

    /**
     * Specify the max tokens to use for the LLM.
     */
    public function withMaxTokens(int $maxTokens): static;

    /**
     * Specify whether to stream the LLM output.
     */
    public function withStreaming(bool $streaming = true): static;

    /**
     * Specify whether to cache the LLM output.
     */
    public function withCaching(bool $useCache = true): static;

    /**
     * Specify additional parameters to pass to the LLM.
     *
     * @param array<string, mixed> $parameters
     */
    public function withParameters(array $parameters): static;

    /**
     * Explicitly set the features for the LLM.
     * This will override the values from the ModelInfo instance.
     */
    public function withFeatures(ModelFeature ...$features): static;

    /**
     * Add a feature to the LLM.
     */
    public function addFeature(ModelFeature $feature): static;

    /**
     * Ignore the model feature checks.
     */
    public function ignoreFeatures(bool $ignoreModelFeatures = true): static;

    /**
     * Explicitly set the model info.
     */
    public function withModelInfo(ModelInfo $modelInfo): static;

    /**
     * Determine whether the LLM is streaming.
     */
    public function isStreaming(): bool;

    /**
     * Determine whether the LLM response should be cached.
     */
    public function shouldCache(): bool;

    /**
     * Get the features for the LLM.
     *
     * @return array<int, \Cortex\ModelInfo\Enums\ModelFeature>
     */
    public function getFeatures(): array;

    /**
     * Get the model for the LLM.
     */
    public function getModel(): string;

    /**
     * Get the model provider for the LLM.
     */
    public function getModelProvider(): ModelProvider;

    /**
     * Get the model info for the LLM.
     */
    public function getModelInfo(): ?ModelInfo;

    /**
     * Get the parameters for the LLM.
     *
     * @return array<string, mixed>
     */
    public function getParameters(): array;

    /**
     * Get the temperature for the LLM.
     */
    public function getTemperature(): ?float;

    /**
     * Get the max tokens for the LLM.
     */
    public function getMaxTokens(): ?int;

    /**
     * Get the structured output config for the LLM.
     */
    public function getStructuredOutputConfig(): ?StructuredOutputConfig;

    /**
     * Get the structured output mode for the LLM.
     */
    public function getStructuredOutputMode(): StructuredOutputMode;

    /**
     * Get the tool config for the LLM.
     */
    public function getToolConfig(): ?ToolConfig;

    /**
     * Set whether the raw provider response should be included in the result, if available.
     */
    public function includeRaw(bool $includeRaw = true): static;

    /**
     * Set whether the output should be parsed.
     * This may be set to false when called in a pipeline context and output parsing
     * is done as part of the next pipeable.
     */
    public function shouldParseOutput(bool $shouldParseOutput = true): static;

    /**
     * Register a listener for when this LLM starts.
     */
    public function onStart(Closure $listener): static;

    /**
     * Register a listener for when this LLM ends.
     */
    public function onEnd(Closure $listener): static;

    /**
     * Register a listener for when this LLM errors.
     */
    public function onError(Closure $listener): static;

    /**
     * Register a listener for when this LLM streams.
     */
    public function onStream(Closure $listener): static;

    /**
     * Register a listener for when the last LLM's stream ends.
     */
    public function onStreamEnd(Closure $listener): static;
}
