<?php

declare(strict_types=1);

namespace Cortex\Tasks;

use Closure;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\LLM\Data\Usage;
use Cortex\Contracts\ChatMemory;
use Cortex\Memory\ChatMemory;
use Cortex\Contracts\Pipeable;
use Cortex\Tasks\Contracts\Task;
use Cortex\Contracts\OutputParser;
use Cortex\Tasks\Concerns\HasTools;
use Cortex\Tasks\Stages\AppendUsage;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\Exceptions\PipelineException;
use Cortex\Tasks\Stages\HandleToolCalls;
use Cortex\Tasks\Stages\AddMessageToMemory;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

abstract class AbstractTask implements Task, Pipeable
{
    use HasTools;

    /**
     * The unique identifier for the task (If not set, it will be generated when the task is invoked).
     */
    protected ?string $id = null;

    /**
     * The memory for the task.
     */
    protected ChatMemory $memory;

    /**
     * The maximum number of tool call iterations for the task.
     */
    protected int $maxIterations = 1;

    /**
     * The prompt for the task.
     */
    protected ?ChatPromptTemplate $prompt = null;

    /**
     * The usage for the task.
     */
    protected Usage $usage;

    /**
     * @param array<string, mixed> $initialPromptVariables
     */
    public function __construct(
        protected array $initialPromptVariables = [],
    ) {
        $this->memory = new ChatMemory(new InMemoryStore($this->messages()));
        $this->usage = Usage::empty();
    }

    /**
     * Define the initial messages for the task.
     */
    abstract public function messages(): MessageCollection;

    /**
     * Get the prompt for the task.
     */
    public function prompt(): ChatPromptTemplate
    {
        return new ChatPromptTemplate([
            new MessagePlaceholder('messages'),
        ], $this->initialPromptVariables);
    }

    public function llm(): LLMContract
    {
        return LLM::provider();
    }

    public function outputParser(): ?OutputParser
    {
        return null;
    }

    public function pipeline(): Pipeline
    {
        $tools = $this->getTools();
        $outputParser = $this->outputParser();

        // If the output parser is set, we don't want to parse the output
        // as part of the ChatResult, as it will be parsed as part of the next pipeable.
        $shouldParseOutput = $outputParser === null;

        return $this->executionPipeline($shouldParseOutput)
            ->when(
                $tools->isNotEmpty(),
                fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(
                    new HandleToolCalls(
                        $tools,
                        $this->memory,
                        $this->executionPipeline($shouldParseOutput),
                        $this->maxIterations,
                    ),
                ),
            )
            ->when(
                $outputParser !== null,
                fn(Pipeline $pipeline): Pipeline => $pipeline->pipe($outputParser),
            );
    }

    /**
     * This is the main pipeline that will be used to generate the output.
     */
    public function executionPipeline(bool $shouldParseOutput = true): Pipeline
    {
        $llm = $this->llm();

        if ($shouldParseOutput === false) {
            $llm = $llm->shouldParseOutput(false);
        }

        return $this->prompt()
            ->pipe($llm)
            ->pipe(new AddMessageToMemory($this->memory))
            ->pipe(new AppendUsage($this->usage));
    }

    public function pipe(Pipeable|callable $pipeable): Pipeline
    {
        return $this->pipeline()->pipe($pipeable);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function invoke(array $input = []): mixed
    {
        $this->id ??= $this->generateId();
        $this->memory->setVariables([
            ...$this->initialPromptVariables,
            ...$input,
        ]);

        return $this->pipeline()->invoke([
            ...$input,
            'messages' => $this->memory->getMessages(),
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function stream(array $input = []): ChatStreamResult
    {
        $this->id ??= $this->generateId();
        $this->memory->setVariables([
            ...$this->initialPromptVariables,
            ...$input,
        ]);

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

    /**
     * @param array<string, mixed> $input
     */
    public function __invoke(array $input = []): mixed
    {
        return $this->invoke($input);
    }

    public function handlePipeable(mixed $payload, Closure $next): mixed
    {
        $payload = match (true) {
            $payload === null => [],
            is_array($payload) => $payload,
            $payload instanceof Arrayable => $payload->toArray(),
            is_object($payload) => get_object_vars($payload),
            default => throw new PipelineException('Invalid input for task.'),
        };

        return $next($this->invoke($payload));
    }

    public function memory(): ChatMemory
    {
        return $this->memory;
    }

    public function usage(): Usage
    {
        return $this->usage;
    }

    public function setId(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    protected function generateId(): string
    {
        return 'task_' . bin2hex(random_bytes(16));
    }
}
