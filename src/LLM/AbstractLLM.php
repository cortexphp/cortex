<?php

declare(strict_types=1);

namespace Cortex\LLM;

use Closure;
use Generator;
use Throwable;
use BackedEnum;
use Cortex\Pipeline;
use Cortex\Support\Utils;
use Cortex\Tools\SchemaTool;
use Cortex\Contracts\ToolKit;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Contracts\Tool;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ToolConfig;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\Pipeline\StreamBuffer;
use Cortex\Contracts\OutputParser;
use Cortex\Events\ChatModelStream;
use Cortex\Events\OutputParserEnd;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Events\OutputParserError;
use Cortex\Events\OutputParserStart;
use Cortex\ModelInfo\Data\ModelInfo;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Exceptions\PipelineException;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\OutputParsers\EnumOutputParser;
use Cortex\Events\Contracts\ChatModelEvent;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\OutputParsers\ClassOutputParser;
use Cortex\Support\Traits\DispatchesEvents;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\OutputParsers\StructuredOutputParser;

abstract class AbstractLLM implements LLM
{
    use CanPipe;
    use DispatchesEvents;

    /**
     * @var array<string, mixed>
     */
    protected array $parameters = [];

    protected ?int $maxTokens = null;

    protected ?float $temperature = null;

    protected ?ToolConfig $toolConfig = null;

    protected ?StructuredOutputConfig $structuredOutputConfig = null;

    protected StructuredOutputMode $structuredOutputMode = StructuredOutputMode::Auto;

    protected ?OutputParser $outputParser = null;

    protected ?string $outputParserError = null;

    protected bool $forceJsonOutput = false;

    protected bool $useCache = false;

    protected bool $streaming = false;

    protected ?ModelInfo $modelInfo = null;

    protected bool $shouldApplyFormatInstructions = false;

    protected bool $shouldParseOutput = true;

    /**
     * @var array<\Cortex\ModelInfo\Enums\ModelFeature>
     */
    protected array $features = [];

    protected bool $includeRaw = false;

    protected ?StreamBuffer $streamBuffer = null;

    public function __construct(
        protected string $model,
        protected ModelProvider $modelProvider,
        protected bool $ignoreModelFeatures = false,
    ) {
        if (! $ignoreModelFeatures) {
            [$this->modelInfo, $this->features] = static::loadModelInfo($modelProvider, $model);
        }
    }

    public function stream(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatStreamResult {
        return $this->withStreaming(true)->invoke($messages, $additionalParameters);
    }

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $this->shouldParseOutput($config->context->shouldParseOutput());

        // This allows any pipeables downstream to add items to the
        // streaming output during a pipeline operation.
        $this->setStreamBuffer($config->stream);

        // Apply LLM configurator if present (allows middleware to modify LLM parameters)
        $llm = $this;

        if (($configurator = $config->getLLMConfigurator()) !== null) {
            $llm = clone $this;
            $llm = $configurator($llm);

            // Clear configurator if it's marked as "once"
            if ($config->shouldClearLLMConfigurator()) {
                $config->clearLLMConfigurator();
            }
        }

        // Invoke the LLM with the given input
        $result = match (true) {
            $payload instanceof MessageCollection, $payload instanceof Message, is_array($payload) => $llm->invoke($payload),
            is_string($payload) => $llm->invoke(new UserMessage($payload)),
            default => throw new PipelineException('Invalid input'),
        };

        // If the result is a stream, we attempt to yield the chunks to the next pipeable
        // And if that happens to be an output parser, we ignore any parsing errors and continue.
        // Otherwise, we return the message as is.
        return $result instanceof ChatStreamResult
            ? new ChatStreamResult(function () use ($result, $config, $next) {
                try {
                    foreach ($result as $chunk) {
                        try {
                            $chunk = $next($chunk, $config);

                            yield from $this->flattenAndYield($chunk, $config, dispatchEvents: true);
                        } catch (OutputParserException) {
                            // Ignore any parsing errors and continue
                        }
                    }
                } catch (Throwable $e) {
                    yield from $this->yieldErrorChunk($e, $config);
                }
            })
            : $next($result, $config);
    }

    protected function flattenAndYield(mixed $content, RuntimeConfig $config, bool $dispatchEvents = false): Generator
    {
        if ($content instanceof ChatStreamResult) {
            // When flattening a nested stream, don't dispatch events here
            // The inner stream's AbstractLLM already dispatched them
            try {
                foreach ($content as $chunk) {
                    yield from $this->flattenAndYield($chunk, $config, dispatchEvents: false);
                }
            } catch (Throwable $e) {
                yield from $this->yieldErrorChunk($e, $config);
            }
        } else {
            $shouldDispatchEvent = $dispatchEvents && $content instanceof ChatGenerationChunk;
            // Dispatch events at the right time based on chunk type:
            // - "Start" events should fire BEFORE the chunk is yielded (so listeners can prepare/initialize)
            // - "End" events should fire AFTER the chunk is yielded (so consumers see the chunk first)
            // - Other events fire before yielding (default behavior)
            $shouldDispatchAfterYield = $shouldDispatchEvent && $content->type->isEnd();

            if ($shouldDispatchEvent && ! $shouldDispatchAfterYield) {
                $config->dispatchEvent(
                    event: new RuntimeConfigStreamChunk($config, $content),
                    dispatchToGlobalDispatcher: false,
                );
            }

            yield $content;

            if ($shouldDispatchEvent && $shouldDispatchAfterYield) {
                $config->dispatchEvent(
                    event: new RuntimeConfigStreamChunk($config, $content),
                    dispatchToGlobalDispatcher: false,
                );
            }
        }
    }

    /**
     * Yield an error chunk and re-throw the exception.
     *
     * This ensures errors during streaming are output to the stream protocol (e.g., Vercel AI SDK)
     * instead of being caught by Laravel's exception handler and output as HTML.
     */
    protected function yieldErrorChunk(Throwable $e, RuntimeConfig $config): Generator
    {
        $config->setException($e);

        $errorChunk = new ChatGenerationChunk(
            type: ChunkType::Error,
            exception: $e,
        );

        $config->dispatchEvent(
            event: new RuntimeConfigStreamChunk($config, $errorChunk),
            dispatchToGlobalDispatcher: false,
        );

        yield $errorChunk;

        throw $e;
    }

    public function output(OutputParser $parser): Pipeline
    {
        return $this->pipe($parser);
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Cortex\JsonSchema\Contracts\JsonSchema|\Closure|string> $tools
     */
    public function withTools(
        array|ToolKit $tools,
        ToolChoice|string $toolChoice = ToolChoice::Auto,
        bool $allowParallelToolCalls = true,
    ): static {
        $this->supportsFeatureOrFail(ModelFeature::ToolCalling);

        $tools = $tools instanceof ToolKit
            ? $tools->getTools()
            : $tools;

        $this->toolConfig = $tools === []
            ? null
            : new ToolConfig(
                Utils::toToolCollection($tools)->all(),
                $toolChoice,
                $allowParallelToolCalls,
            );

        return $this;
    }

    /**
     * Add a tool to the LLM.
     */
    public function addTool(
        Tool|Closure|string $tool,
        ToolChoice|string $toolChoice = ToolChoice::Auto,
        bool $allowParallelToolCalls = true,
    ): static {
        return $this->withTools([
            ...($this->toolConfig->tools ?? []),
            $tool,
        ], $toolChoice, $allowParallelToolCalls);
    }

    protected function withStructuredOutputConfig(
        ObjectSchema|StructuredOutputConfig $schema,
        ?string $name = null,
        ?string $description = null,
        bool $strict = true,
    ): static {
        $this->supportsFeatureOrFail(ModelFeature::StructuredOutput);

        $this->structuredOutputConfig = $schema instanceof StructuredOutputConfig
            ? $schema
            : new StructuredOutputConfig($schema, $name, $description, $strict);

        return $this;
    }

    /**
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema $output
     */
    public function withStructuredOutput(
        ObjectSchema|string $output,
        ?string $name = null,
        ?string $description = null,
        bool $strict = true,
        StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
    ): static {
        $this->structuredOutputMode = $outputMode;
        [$schema, $outputParser] = $this->resolveSchemaAndOutputParser($output, $strict);

        $this->withOutputParser($outputParser);

        if ($outputMode === StructuredOutputMode::Tool) {
            $this->supportsFeatureOrFail(ModelFeature::ToolCalling);

            return $this->withTools([new SchemaTool($schema, $description)], ToolChoice::Required);
        }

        if ($outputMode === StructuredOutputMode::Auto) {
            if ($this->supportsFeature(ModelFeature::StructuredOutput)) {
                return $this->withStructuredOutputConfig(
                    $schema,
                    $name,
                    $description,
                    $strict,
                );
            }

            if ($this->supportsFeature(ModelFeature::ToolCalling)) {
                return $this->withTools([new SchemaTool($schema, $description)], ToolChoice::Required);
            }
        }

        return $this->forceJsonOutput()->shouldApplyFormatInstructions(true);
    }

    public function forceJsonOutput(): static
    {
        $this->supportsFeatureOrFail(ModelFeature::JsonOutput);

        $this->forceJsonOutput = true;

        return $this;
    }

    public function withModel(string $model): static
    {
        $this->model = $model;

        if (! $this->ignoreModelFeatures) {
            [$this->modelInfo, $this->features] = static::loadModelInfo($this->modelProvider, $model);
        }

        return $this;
    }

    public function withTemperature(?float $temperature): static
    {
        $this->temperature = $temperature;

        return $this;
    }

    public function withMaxTokens(?int $maxTokens): static
    {
        $this->maxTokens = $maxTokens;

        return $this;
    }

    public function withStreaming(bool $streaming = true): static
    {
        $this->streaming = $streaming;

        return $this;
    }

    public function withCaching(bool $useCache = true): static
    {
        $this->useCache = $useCache;

        return $this;
    }

    public function withParameters(array $parameters): static
    {
        $this->parameters = $parameters;

        return $this;
    }

    public function withOutputParser(OutputParser $outputParser): static
    {
        $this->outputParser = $outputParser;

        return $this;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * @return array<string, mixed>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    public function getTemperature(): ?float
    {
        return $this->temperature;
    }

    public function getMaxTokens(): ?int
    {
        return $this->maxTokens;
    }

    public function getToolConfig(): ?ToolConfig
    {
        return $this->toolConfig;
    }

    public function isStreaming(): bool
    {
        return $this->streaming;
    }

    /**
     * Determine if the LLM response should be cached.
     */
    public function shouldCache(): bool
    {
        return $this->useCache;
    }

    /**
     * Determine if the LLM supports a specific feature.
     */
    public function supportsFeature(ModelFeature $feature): bool
    {
        if ($this->ignoreModelFeatures) {
            return true;
        }

        return in_array($feature, $this->getFeatures(), true);
    }

    public function supportsFeatureOrFail(ModelFeature $feature): void
    {
        if (! $this->supportsFeature($feature)) {
            throw new LLMException('LLM does not support ' . $feature->value . '.');
        }
    }

    public function getModelInfo(): ?ModelInfo
    {
        return $this->modelInfo;
    }

    public function getModelProvider(): ModelProvider
    {
        return $this->modelProvider;
    }

    public function getOutputParserError(): ?string
    {
        return $this->outputParserError;
    }

    public function getStructuredOutputConfig(): ?StructuredOutputConfig
    {
        return $this->structuredOutputConfig;
    }

    public function getStructuredOutputMode(): StructuredOutputMode
    {
        return $this->structuredOutputMode;
    }

    /**
     * @return array<\Cortex\ModelInfo\Enums\ModelFeature>
     */
    public function getFeatures(): array
    {
        return $this->features;
    }

    /**
     * Explicitly set the model info for the LLM.
     * This will override the values from the ModelProvider instance and the features.
     */
    public function withModelInfo(ModelInfo $modelInfo): static
    {
        $this->modelInfo = $modelInfo;
        $this->features = $modelInfo->features ?? [];

        return $this;
    }

    public function withFeatures(ModelFeature ...$features): static
    {
        $this->features = $features;

        return $this;
    }

    public function addFeature(ModelFeature $feature): static
    {
        $this->features[] = $feature;

        return $this;
    }

    public function ignoreFeatures(bool $ignoreModelFeatures = true): static
    {
        $this->ignoreModelFeatures = $ignoreModelFeatures;

        return $this;
    }

    /**
     * Set whether the output parser format instructions should be applied to the messages.
     */
    public function shouldApplyFormatInstructions(bool $applyFormatInstructions = true): static
    {
        $this->shouldApplyFormatInstructions = $applyFormatInstructions;

        return $this;
    }

    public function onStart(Closure $listener): static
    {
        return $this->on(ChatModelStart::class, $listener);
    }

    public function onEnd(Closure $listener): static
    {
        return $this->on(ChatModelEnd::class, $listener);
    }

    public function onError(Closure $listener): static
    {
        return $this->on(ChatModelError::class, $listener);
    }

    public function onStream(Closure $listener): static
    {
        return $this->on(ChatModelStream::class, $listener);
    }

    public function onStreamEnd(Closure $listener): static
    {
        return $this->on(ChatModelStreamEnd::class, $listener);
    }

    /**
     * Apply the given format instructions to the messages.
     *
     * @return \Cortex\LLM\Data\Messages\MessageCollection<int, \Cortex\LLM\Contracts\Message>
     */
    protected static function applyFormatInstructions(
        MessageCollection $messages,
        string $formatInstructions,
    ): MessageCollection {
        if (! $messages->hasMessageByRole(MessageRole::System)) {
            $messages->prepend(new SystemMessage($formatInstructions));
        } else {
            $messages = $messages->map(function (Message $message) use ($formatInstructions): Message {
                if ($message->role() === MessageRole::System) {
                    return $message->cloneWithContent($message->text() . "\n\n" . $formatInstructions);
                }

                return $message;
            });
        }

        return $messages;
    }

    public function shouldParseOutput(bool $shouldParseOutput = true): static
    {
        $this->shouldParseOutput = $shouldParseOutput;

        return $this;
    }

    public function includeRaw(bool $includeRaw = true): static
    {
        $this->includeRaw = $includeRaw;

        return $this;
    }

    protected function applyOutputParserIfApplicable(
        ChatGeneration|ChatGenerationChunk $generationOrChunk,
    ): ChatGeneration|ChatGenerationChunk {
        if ($this->shouldParseOutput && $this->outputParser !== null) {
            try {
                $this->dispatchEvent(new OutputParserStart($this->outputParser, $generationOrChunk));
                $parsedOutput = $this->outputParser->parse($generationOrChunk);
                $this->dispatchEvent(new OutputParserEnd($this->outputParser, $parsedOutput));

                $generationOrChunk = $generationOrChunk->cloneWithParsedOutput($parsedOutput);
            } catch (OutputParserException $e) {
                $this->dispatchEvent(new OutputParserError($this->outputParser, $generationOrChunk, $e));
                $this->outputParserError = $e->getMessage();
            }
        }

        return $generationOrChunk;
    }

    /**
     * Apply the format instructions to the messages if applicable.
     *
     * @return \Cortex\LLM\Data\Messages\MessageCollection<int, \Cortex\LLM\Contracts\Message>
     */
    protected function applyFormatInstructionsIfApplicable(
        MessageCollection $messages,
    ): MessageCollection {
        if ($this->shouldApplyFormatInstructions && $formatInstructions = $this->outputParser?->formatInstructions()) {
            return static::applyFormatInstructions($messages, $formatInstructions);
        }

        return $messages;
    }

    /**
     * Resolve the messages to be used for the LLM.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Contracts\Message|non-empty-array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string $messages
     *
     * @throws \Cortex\Exceptions\LLMException If no messages are provided
     *
     * @return \Cortex\LLM\Data\Messages\MessageCollection<int, \Cortex\LLM\Contracts\Message>
     */
    protected function resolveMessages(
        MessageCollection|Message|array|string $messages,
    ): MessageCollection {
        $messages = Utils::toMessageCollection($messages)->withoutPlaceholders();

        if ($messages->isEmpty()) {
            throw new LLMException('You must provide at least one message to the LLM.');
        }

        return $this->applyFormatInstructionsIfApplicable($messages);
    }

    /**
     * Resolve the schema and output parser from the given output type.
     *
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema $outputType
     *
     * @return array{\Cortex\JsonSchema\Types\ObjectSchema, \Cortex\Contracts\OutputParser}
     */
    protected function resolveSchemaAndOutputParser(ObjectSchema|string $outputType, bool $strict = true): array
    {
        if ($outputType instanceof ObjectSchema) {
            return [$outputType, new StructuredOutputParser($outputType, $strict)];
        }

        if (enum_exists($outputType) && is_subclass_of($outputType, BackedEnum::class)) {
            $enumSchema = Schema::fromEnum($outputType);
            $title = $enumSchema->getTitle() ?? class_basename($outputType);

            $schema = new ObjectSchema($title);
            $schema->properties($enumSchema);

            return [$schema, new EnumOutputParser($outputType)];
        }

        if (class_exists($outputType)) {
            $schema = Schema::fromClass($outputType);
            $schema->title($schema->getTitle() ?? class_basename($outputType));

            return [$schema, new ClassOutputParser($outputType, $strict)];
        }

        throw new LLMException('Unsupported output type: ' . $outputType);
    }

    /**
     * Load the model info for the LLM.
     *
     * @return array{\Cortex\ModelInfo\Data\ModelInfo|null, array<\Cortex\ModelInfo\Enums\ModelFeature>}
     */
    protected static function loadModelInfo(ModelProvider $modelProvider, string $model): array
    {
        $modelInfo = $modelProvider->info($model);
        $features = $modelInfo->features ?? [];

        return [$modelInfo, $features];
    }

    protected function setStreamBuffer(StreamBuffer $streamBuffer): static
    {
        $this->streamBuffer = $streamBuffer;

        return $this;
    }

    /**
     * Check if an event belongs to this LLM instance.
     */
    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $event instanceof ChatModelEvent && $event->llm === $this;
    }
}
