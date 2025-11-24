<?php

declare(strict_types=1);

namespace Cortex\Agents;

use Closure;
use Cortex\Pipeline;
use Cortex\Support\Utils;
use Cortex\LLM\Data\Usage;
use Cortex\Prompts\Prompt;
use Cortex\Events\AgentEnd;
use Cortex\Contracts\ToolKit;
use Cortex\Events\AgentStart;
use Cortex\JsonSchema\Schema;
use Cortex\Memory\ChatMemory;
use UnexpectedValueException;
use Cortex\Contracts\Pipeable;
use Cortex\Events\PipelineEnd;
use Cortex\Events\AgentStepEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\PipelineError;
use Cortex\Events\PipelineStart;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Cortex\LLM\Contracts\Message;
use Cortex\Memory\Contracts\Store;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Illuminate\Support\Collection;
use Cortex\Events\AgentStreamChunk;
use Cortex\Agents\Stages\AppendUsage;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Events\Contracts\AgentEvent;
use Cortex\Exceptions\GenericException;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\Agents\Stages\HandleToolCalls;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\Agents\Stages\TrackAgentStepEnd;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\JsonSchema\Contracts\JsonSchema;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Support\Traits\DispatchesEvents;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\Agents\Stages\AddMessageToMemory;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\Agents\Stages\TrackAgentStepStart;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Contracts\ChatMemory as ChatMemoryContract;

class Agent implements Pipeable
{
    use CanPipe;
    use DispatchesEvents;

    protected LLMContract $llm;

    protected ChatPromptTemplate $prompt;

    protected ObjectSchema|string|null $output = null;

    protected ChatMemoryContract $memory;

    protected Pipeline $pipeline;

    protected ?RuntimeConfig $runtimeConfig = null;

    /**
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\JsonSchema>|null $output
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>|\Cortex\Contracts\ToolKit $tools
     * @param array<string, mixed> $initialPromptVariables
     */
    public function __construct(
        protected string $name,
        ChatPromptTemplate|ChatPromptBuilder|string|null $prompt = null,
        LLMContract|string|null $llm = null,
        protected ?string $description = null,
        protected array|ToolKit $tools = [],
        protected ToolChoice|string $toolChoice = ToolChoice::Auto,
        ObjectSchema|array|string|null $output = null,
        protected StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
        protected ?Store $memoryStore = null,
        protected array $initialPromptVariables = [],
        protected int $maxSteps = 5,
        protected bool $strict = true,
    ) {
        $this->prompt = self::buildPromptTemplate($prompt, $strict, $initialPromptVariables);
        $this->memory = self::buildMemory($this->prompt, $this->memoryStore);
        $this->output = self::buildOutput($output);
        $this->llm = self::buildLLM(
            $this->prompt,
            $this->name,
            $llm,
            $this->tools,
            $this->toolChoice,
            $this->output,
            $this->outputMode,
            $this->strict,
        );
        $this->pipeline = $this->pipeline();
    }

    public function pipeline(): Pipeline
    {
        $tools = Utils::toToolCollection($this->getTools());
        $executionStages = $this->executionStages();

        return new Pipeline(...$executionStages)
            ->when(
                $tools->isNotEmpty(),
                fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(
                    new HandleToolCalls($tools, $this->memory, $executionStages, $this->maxSteps),
                ),
            );
    }

    /**
     * Get the execution stages that will be used to generate the output.
     * These stages are executed once initially, and then re-executed by HandleToolCalls
     * when tool calls are made.
     *
     * @return array<\Cortex\Contracts\Pipeable|\Closure>
     */
    protected function executionStages(): array
    {
        return [
            new TrackAgentStepStart($this),
            $this->prompt,
            $this->llm,
            new AddMessageToMemory($this->memory),
            new AppendUsage(),
            new TrackAgentStepEnd($this),
        ];
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     */
    public function invoke(array $messages = [], array $input = [], ?RuntimeConfig $config = null): ChatResult
    {
        return $this->invokePipeline(
            messages: $messages,
            input: $input,
            config: $config,
            streaming: false,
        );
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     *
     * @return \Cortex\LLM\Data\ChatStreamResult<\Cortex\LLM\Data\ChatGenerationChunk>
     */
    public function stream(array $messages = [], array $input = [], ?RuntimeConfig $config = null): ChatStreamResult
    {
        return $this->invokePipeline(
            messages: $messages,
            input: $input,
            config: $config,
            streaming: true,
        );
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     *
     * @return ($streaming is true ? \Cortex\LLM\Data\ChatStreamResult : \Cortex\LLM\Data\ChatResult)
     */
    public function __invoke(
        array $messages = [],
        array $input = [],
        ?RuntimeConfig $config = null,
        bool $streaming = false,
    ): ChatResult|ChatStreamResult {
        return $this->invokePipeline(
            messages: $messages,
            input: $input,
            config: $config,
            streaming: $streaming,
        );
    }

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $messages = match (true) {
            $payload instanceof MessageCollection => $payload->all(),
            $payload instanceof Message => [$payload],
            default => [],
        };

        $input = match (true) {
            $payload === null => [],
            is_array($payload) => $payload,
            $payload instanceof Arrayable => $payload->toArray(),
            is_object($payload) => get_object_vars($payload),
            default => [],
        };

        return $next($this->invoke($messages, $input, $config), $config);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getPrompt(): ChatPromptTemplate
    {
        return $this->prompt;
    }

    /**
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>
     */
    public function getTools(): array
    {
        return $this->tools instanceof ToolKit
            ? $this->tools->getTools()
            : $this->tools;
    }

    public function getLLM(): LLMContract
    {
        return $this->llm;
    }

    public function getMemory(): ChatMemoryContract
    {
        return $this->memory;
    }

    public function getTotalUsage(): Usage
    {
        return $this->runtimeConfig?->context?->getUsageSoFar() ?? Usage::empty();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \Cortex\Agents\Data\Step>
     */
    public function getSteps(): Collection
    {
        return $this->runtimeConfig?->context?->getSteps() ?? collect();
    }

    public function getRuntimeConfig(): ?RuntimeConfig
    {
        return $this->runtimeConfig;
    }

    /**
     * Register a listener for the start of the agent.
     */
    public function onStart(Closure $listener): self
    {
        return $this->on(AgentStart::class, $listener);
    }

    /**
     * Register a listener for the end of the agent.
     */
    public function onEnd(Closure $listener): self
    {
        return $this->on(AgentEnd::class, $listener);
    }

    /**
     * Register a listener for the start of an agent step.
     */
    public function onStepStart(Closure $listener): self
    {
        return $this->on(AgentStepStart::class, $listener);
    }

    /**
     * Register a listener for the end of an agent step.
     */
    public function onStepEnd(Closure $listener): self
    {
        return $this->on(AgentStepEnd::class, $listener);
    }

    /**
     * Register a listener for the error of an agent step.
     */
    public function onStepError(Closure $listener): self
    {
        return $this->on(AgentStepError::class, $listener);
    }

    /**
     * Convenience method to listen for chunks of the LLM stream.
     */
    public function onChunk(Closure $listener): self
    {
        $this->llm->onStream($listener);

        return $this;
    }

    public function withLLM(LLMContract|string|null $llm): self
    {
        $this->llm = self::buildLLM(
            $this->prompt,
            $this->name,
            $llm,
            $this->tools,
            $this->toolChoice,
            $this->output,
            $this->outputMode,
            $this->strict,
        );

        return $this;
    }

    /**
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\JsonSchema>|null $output
     */
    public function withOutput(ObjectSchema|array|string|null $output): self
    {
        $this->output = self::buildOutput($output);

        return $this->withLLM($this->llm);
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     *
     * @return ($streaming is true ? \Cortex\LLM\Data\ChatStreamResult : \Cortex\LLM\Data\ChatResult)
     */
    protected function invokePipeline(
        array $messages = [],
        array $input = [],
        ?RuntimeConfig $config = null,
        bool $streaming = false,
    ): ChatResult|ChatStreamResult {
        $config ??= new RuntimeConfig();

        if ($streaming) {
            $config->onStreamChunk(function (RuntimeConfigStreamChunk $event): void {
                $this->dispatchEvent(new AgentStreamChunk($this, $event->chunk, $event->config));

                if ($event->chunk->type === ChunkType::StepStart) {
                    $this->dispatchEvent(new AgentStepStart($this, $event->config));
                } elseif ($event->chunk->type === ChunkType::StepEnd) {
                    $this->dispatchEvent(new AgentStepEnd($this, $event->config));
                }
            });
        }

        $this->memory
            ->setMessages($this->memory->getMessages()->merge($messages))
            ->setVariables([
                ...$this->initialPromptVariables,
                ...$input,
            ]);

        $payload = [
            ...$input,
            'messages' => $this->memory->getMessages(),
        ];

        $pipeline = $this->pipeline
            ->enableStreaming($streaming)
            ->onStart(function (PipelineStart $event): void {
                $this->withRuntimeConfig($event->config);
                $this->dispatchEvent(new AgentStart($this, $this->runtimeConfig));
            })
            ->when($streaming, function (Pipeline $pipeline): Pipeline {
                return $pipeline->onLastLLMStreamEnd(function (): void {
                    $this->dispatchEvent(new AgentEnd($this, $this->runtimeConfig));
                });
            }, function (Pipeline $pipeline): Pipeline {
                return $pipeline->onEnd(function (PipelineEnd $event): void {
                    $this->withRuntimeConfig($event->config);
                    $this->dispatchEvent(new AgentEnd($this, $this->runtimeConfig));
                });
            })
            ->onError(function (PipelineError $event): void {
                $this->withRuntimeConfig($event->config);
                $this->dispatchEvent(new AgentStepError($this, $event->exception, $event->config));
            });

        return $pipeline->invoke($payload, $config);
    }

    /**
     * Build the prompt template for the agent.
     *
     * @param array<string, mixed> $initialPromptVariables
     */
    protected static function buildPromptTemplate(
        ChatPromptTemplate|ChatPromptBuilder|string|null $prompt = null,
        bool $strict = true,
        array $initialPromptVariables = [],
    ): ChatPromptTemplate {
        $promptTemplate = match (true) {
            $prompt === null => new ChatPromptTemplate([], $initialPromptVariables),
            is_string($prompt) => Prompt::builder('chat')
                ->messages([new SystemMessage($prompt)])
                ->strict($strict)
                ->initialVariables($initialPromptVariables)
                ->build(),
            $prompt instanceof ChatPromptBuilder => $prompt->build(),
            default => $prompt,
        };

        $promptTemplate->addMessage(new MessagePlaceholder('messages'));

        return $promptTemplate;
    }

    /**
     * Build the memory instance for the agent.
     */
    protected static function buildMemory(ChatPromptTemplate $prompt, ?Store $memoryStore = null): ChatMemoryContract
    {
        $memoryStore ??= new InMemoryStore();
        $memoryStore->setMessages($prompt->messages->withoutPlaceholders());

        return new ChatMemory($memoryStore);
    }

    /**
     * Build the LLM instance for the agent.
     *
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>|\Cortex\Contracts\ToolKit $tools
     */
    protected static function buildLLM(
        ChatPromptTemplate $prompt,
        string $name,
        LLMContract|string|null $llm = null,
        array|ToolKit $tools = [],
        ToolChoice|string $toolChoice = ToolChoice::Auto,
        ObjectSchema|string|null $output = null,
        StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
        bool $strict = true,
    ): LLMContract {
        $llm = $llm !== null
            ? Utils::llm($llm)
            : $prompt->metadata?->llm() ?? Utils::llm($llm);

        // The LLM instance will already contain the configuration from
        // the prompt metadata if it was provided.
        // Below those can be overridden.

        if ($tools !== []) {
            $llm->withTools($tools, $toolChoice);
        }

        if ($output !== null) {
            $llm->withStructuredOutput(
                output: $output,
                name: $name,
                strict: $strict,
                outputMode: $outputMode,
            );
        }

        return $llm;
    }

    /**
     * Build the output schema for the agent.
     *
     * @param class-string|class-string<\BackedEnum>|\Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\JsonSchema>|null $output
     *
     * @throws \Cortex\Exceptions\GenericException
     */
    protected static function buildOutput(ObjectSchema|array|string|null $output): ObjectSchema|string|null
    {
        if (is_array($output)) {
            try {
                collect($output)->ensure(JsonSchema::class);
            } catch (UnexpectedValueException $e) {
                throw new GenericException('Invalid output schema: ' . $e->getMessage(), previous: $e);
            }

            return Schema::object()->properties(...$output);
        }

        return $output;
    }

    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $event instanceof AgentEvent && $event->agent === $this;
    }

    protected function withRuntimeConfig(RuntimeConfig $runtimeConfig): self
    {
        $this->runtimeConfig = $runtimeConfig;

        return $this;
    }
}
