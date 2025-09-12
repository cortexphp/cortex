<?php

declare(strict_types=1);

namespace Cortex\Agents;

use Closure;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\Support\Utils;
use Cortex\LLM\Data\Usage;
use Cortex\Prompts\Prompt;
use Cortex\Memory\ChatMemory;
use InvalidArgumentException;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\LLM\Contracts\Message;
use Cortex\Tasks\Stages\AppendUsage;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\Exceptions\PipelineException;
use Cortex\Tasks\Stages\HandleToolCalls;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Tasks\Stages\AddMessageToMemory;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class Agent implements Pipeable
{
    protected LLMContract $llm;

    protected ChatPromptTemplate $prompt;

    protected ChatMemory $memory;

    protected Usage $usage;

    /**
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema $output
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     * @param array<string, mixed> $initialPromptVariables
     */
    public function __construct(
        protected string $name,
        ChatPromptTemplate|ChatPromptBuilder|string|null $prompt = null,
        ?LLMContract $llm = null,
        protected ?string $description = null,
        protected array $tools = [],
        protected ToolChoice|string $toolChoice = ToolChoice::Auto,
        protected ObjectSchema|string|null $output = null,
        protected array $initialPromptVariables = [],
        protected int $maxSteps = 1,
        protected bool $strict = true,
    ) {
        if ($prompt !== null) {
            $this->prompt = match (true) {
                is_string($prompt) => Prompt::builder('chat')
                    ->messages([
                        new SystemMessage($prompt),
                    ])
                    ->strict($this->strict)
                    ->initialVariables($this->initialPromptVariables)
                    ->build(),
                $prompt instanceof ChatPromptBuilder => $prompt->build(),
                $prompt instanceof ChatPromptTemplate => $prompt,
                default => throw new InvalidArgumentException('Invalid prompt type.'),
            };

            $this->prompt->addMessage(new MessagePlaceholder('messages'));
        } else {
            $this->prompt = new ChatPromptTemplate([
                new MessagePlaceholder('messages'),
            ], $this->initialPromptVariables);
        }

        $this->memory = new ChatMemory(new InMemoryStore($this->prompt->messages->withoutPlaceholders()));
        $this->usage = Usage::empty();

        $this->llm = $llm ?? LLM::provider();

        if ($this->tools !== []) {
            $this->llm->withTools($this->tools, $this->toolChoice);
        }

        if ($this->output !== null) {
            $this->llm->withStructuredOutput(
                output: $this->output,
                name: $this->name,
                strict: $this->strict,
            );
        }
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
    public function invoke(array $messages = [], array $input = []): mixed
    {
        // $this->id ??= $this->generateId();
        $this->memory->setVariables([
            ...$this->initialPromptVariables,
            ...$input,
        ]);

        $messages = $this->memory->getMessages()->merge($messages);
        $this->memory->setMessages($messages);

        return $this->pipeline()->invoke([
            ...$input,
            'messages' => $this->memory->getMessages(),
        ]);
    }

    /**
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

        return $this->pipeline()->stream([
            ...$input,
            'messages' => $this->memory->getMessages(),
        ]);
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

        return $next($this->invoke($payload));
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
        return $this->tools;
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
}
