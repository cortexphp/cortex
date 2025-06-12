<?php

declare(strict_types=1);

namespace Cortex\Tasks\Builders\Concerns;

use Closure;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\Support\Utils;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Tasks\Contracts\Task;
use Cortex\Contracts\OutputParser;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Prompts\Templates\ChatPromptTemplate;

/** @mixin \Cortex\Contracts\TaskBuilder */
trait BuildsTasks
{
    /**
     * The name of the task.
     */
    protected ?string $name = null;

    /**
     * The description of the task.
     */
    protected ?string $description = null;

    /**
     * The system prompt for the task.
     */
    protected ?string $system = null;

    /**
     * The user message for the task.
     *
     * @var string|\Cortex\LLM\Contracts\Content[]|null
     */
    protected string|array|null $userMessage = null;

    /**
     * The prompt for the task.
     */
    protected ?ChatPromptTemplate $prompt = null;

    /**
     * The LLM instance for the task.
     */
    protected ?LLMContract $llm = null;

    /**
     * The initial prompt variables for the task.
     *
     * @var array<string, mixed>
     */
    protected array $initialPromptVariables = [];

    /**
     * @var array<int, \Cortex\LLM\Contracts\Message>
     */
    protected array $messages = [];

    /**
     * The output parser for the task.
     */
    protected ?OutputParser $outputParser = null;

    /**
     * @var array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>
     */
    protected array $tools = [];

    /**
     * The tool choice for the task.
     */
    protected ToolChoice|string $toolChoice = ToolChoice::Auto;

    /**
     * Whether to return raw assistant message from the llm.
     */
    protected bool $rawOutput = false;

    /**
     * The maximum number of tool call iterations for the task.
     */
    protected int $maxIterations = 1;

    /**
     * Set the name of the task.
     */
    public function name(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Set the description of the task.
     */
    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Set the system message for the task.
     */
    public function system(string $system): self
    {
        $this->system = $system;

        return $this;
    }

    /**
     * Set the user message for the task.
     *
     * @param string|\Cortex\LLM\Contracts\Content[] $userMessage
     */
    public function user(string|array $userMessage): self
    {
        $this->userMessage = $userMessage;

        return $this;
    }

    /**
     * Set the prompt for the task.
     */
    public function prompt(ChatPromptTemplate $prompt): self
    {
        $this->prompt = $prompt;

        return $this;
    }

    /**
     * Set the messages for the task.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message> $messages
     */
    public function messages(MessageCollection|array $messages): self
    {
        $this->messages = Utils::toMessageCollection($messages)->all();

        return $this;
    }

    /**
     * Set the LLM instance for the task.
     */
    public function llm(LLMContract|string $provider, Closure|string|null $model = null): self
    {
        $llm = $provider instanceof LLMContract
            ? $provider
            : LLM::provider($provider);

        if (is_string($model)) {
            $llm->withModel($model);
        } elseif ($model instanceof Closure) {
            $llm = $model($llm);
        }

        $this->llm = $llm;

        return $this;
    }

    /**
     * Set the initial prompt variables for the task.
     * This will be passed to the prompt on initialisation.
     *
     * @param array<string, mixed> $variables
     */
    public function initialPromptVariables(array $variables): self
    {
        $this->initialPromptVariables = $variables;

        return $this;
    }

    /**
     * Set the available tools for the task.
     *
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     */
    public function tools(array $tools, ToolChoice|string|null $toolChoice = null): self
    {
        $this->tools = $tools;

        if ($toolChoice !== null) {
            $this->toolChoice($toolChoice);
        }

        return $this;
    }

    /**
     * Set the tool choice for the task.
     */
    public function toolChoice(ToolChoice|string $toolChoice): self
    {
        $this->toolChoice = $toolChoice;

        return $this;
    }

    /**
     * Set the output parser for the task.
     */
    public function outputParser(?OutputParser $outputParser): self
    {
        $this->outputParser = $outputParser;

        return $this;
    }

    /**
     * Set the maximum number of tool call iterations for the task.
     */
    public function maxIterations(int $maxIterations): self
    {
        $this->maxIterations = $maxIterations;

        return $this;
    }

    /**
     * Convenience method to build and pipe the task.
     */
    public function pipe(Pipeable|callable $pipeable): Pipeline
    {
        return $this->build()->pipe($pipeable);
    }

    /**
     * Convenience method to build and invoke the task.
     *
     * @param array<string, mixed> $payload
     */
    public function invoke(array $payload = []): mixed
    {
        return $this->build()->invoke($payload);
    }

    /**
     * Convenience method to build and stream the task.
     *
     * @param array<string, mixed> $payload
     */
    public function stream(array $payload = []): ChatStreamResult
    {
        return $this->build()->stream($payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function __invoke(array $payload = []): mixed
    {
        return $this->invoke($payload);
    }

    /**
     * Make the builder pipeable by deferring to the built task
     */
    public function handlePipeable(mixed $payload, Closure $next): mixed
    {
        return $this->build()->handlePipeable($payload, $next);
    }

    /**
     * Set whether to return raw assistant message from the llm.
     */
    public function raw(bool $rawOutput = true): self
    {
        $this->rawOutput = $rawOutput;

        return $this;
    }

    /**
     * Get the output parser for the task.
     */
    public function getOutputParser(): ?OutputParser
    {
        // If raw output is enabled, the output parser will be null.
        return $this->rawOutput
            ? null
            : $this->outputParser ?? static::defaultOutputParser();
    }

    /**
     * Build the task.
     */
    abstract public function build(): Task;

    /**
     * Get the default output parser for the task.
     */
    abstract protected function defaultOutputParser(): OutputParser;
}
