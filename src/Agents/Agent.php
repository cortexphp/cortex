<?php

declare(strict_types=1);

namespace Cortex\Agents;

use Closure;
use Cortex\Pipeline;
use Cortex\Support\Utils;
use Cortex\LLM\Data\Usage;
use Cortex\Prompts\Prompt;
use Cortex\Contracts\ToolKit;
use Cortex\Memory\ChatMemory;
use UnexpectedValueException;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Memory\Contracts\Store;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\Agents\Stages\AppendUsage;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Exceptions\GenericException;
use Cortex\JsonSchema\Contracts\Schema;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\Exceptions\PipelineException;
use Cortex\Agents\Stages\HandleToolCalls;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\SystemMessage;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\Agents\Stages\AddMessageToMemory;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Contracts\ChatMemory as ChatMemoryContract;

class Agent implements Pipeable
{
    protected LLMContract $llm;

    protected ChatPromptTemplate $prompt;

    protected ChatMemoryContract $memory;

    protected Usage $usage;

    protected ObjectSchema|string|null $output = null;

    /**
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema $output
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>|\Cortex\Contracts\ToolKit $tools
     * @param class-string<\BackedEnum>|class-string|Cortex\JsonSchema\Types\ObjectSchema|array<array-key, \Cortex\JsonSchema\Contracts\Schema>|null $output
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
        $this->usage = Usage::empty();
    }

    public function pipeline(bool $shouldParseOutput = true): Pipeline
    {
        $tools = Utils::toToolCollection($this->getTools());

        return $this->executionPipeline($shouldParseOutput)
            ->when(
                $tools->isNotEmpty(),
                fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(
                    new HandleToolCalls(
                        $tools,
                        $this->memory,
                        $this->executionPipeline($shouldParseOutput),
                        $this->maxSteps,
                    ),
                ),
            );
    }

    /**
     * This is the main pipeline that will be used to generate the output.
     */
    public function executionPipeline(bool $shouldParseOutput = true): Pipeline
    {
        return $this->prompt
            ->pipe($this->llm->shouldParseOutput($shouldParseOutput))
            ->pipe(new AddMessageToMemory($this->memory))
            ->pipe(new AppendUsage($this->usage));
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     */
    public function invoke(array $messages = [], array $input = []): ChatResult
    {
        // $this->id ??= $this->generateId();
        $this->memory->setVariables([
            ...$this->initialPromptVariables,
            ...$input,
        ]);

        $messages = $this->memory->getMessages()->merge($messages);
        $this->memory->setMessages($messages);

        /** @var \Cortex\LLM\Data\ChatResult $result */
        $result = $this->pipeline()->disableStreaming()->invoke([
            ...$input,
            'messages' => $this->memory->getMessages(),
        ]);

        return $result;
    }

    /**
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     */
    public function stream(array $messages = [], array $input = []): ChatStreamResult
    {
        // $this->id ??= $this->generateId();
        $this->memory->setVariables([
            ...$this->initialPromptVariables,
            ...$input,
        ]);

        $messages = $this->memory->getMessages()->merge($messages);
        $this->memory->setMessages($messages);

        /** @var \Cortex\LLM\Data\ChatStreamResult $result */
        $result = $this->pipeline()->stream([
            ...$input,
            'messages' => $this->memory->getMessages(),
        ]);

        // Ensure that any nested ChatStreamResults are flattened
        // so that the stream is a single stream of chunks.
        // TODO: This breaks things like the JSON output parser.
        // return $result->flatten();

        return $result;
    }

    public function pipe(Pipeable|callable $pipeable): Pipeline
    {
        return $this->pipeline()->pipe($pipeable);
    }

    public function handlePipeable(mixed $payload, Closure $next): mixed
    {
        $payload = match (true) {
            $payload === null => [],
            is_array($payload) => $payload,
            $payload instanceof Arrayable => $payload->toArray(),
            is_object($payload) => get_object_vars($payload),
            default => throw new PipelineException('Invalid input for agent.'),
        };

        return $next($this->invoke(input: $payload));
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

    public function getMemory(): ChatMemory
    {
        return $this->memory;
    }

    public function getUsage(): Usage
    {
        return $this->usage;
    }

    /**
     * Build the prompt template for the agent.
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
        $store = $memoryStore ?? new InMemoryStore();
        $store->setMessages($prompt->messages->withoutPlaceholders());

        return new ChatMemory($store);
    }

    /**
     * Build the LLM instance for the agent.
     */
    protected static function buildLLM(
        ChatPromptTemplate $prompt,
        string $name,
        LLMContract|string|null $llm = null,
        array $tools = [],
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
     * @throws \Cortex\Exceptions\GenericException
     */
    protected static function buildOutput(ObjectSchema|array|string|null $output): ObjectSchema|string|null
    {
        if (is_array($output)) {
            try {
                collect($output)->ensure(Schema::class);
            } catch (UnexpectedValueException $e) {
                throw new GenericException('Invalid output schema: ' . $e->getMessage(), previous: $e);
            }

            return SchemaFactory::object()->properties(...$output);
        }

        return $output;
    }
}
