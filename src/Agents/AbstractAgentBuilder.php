<?php

declare(strict_types=1);

namespace Cortex\Agents;

use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Memory\Contracts\Store;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Agents\Contracts\AgentBuilder;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Agents\Contracts\AfterModelMiddleware;
use Cortex\Agents\Contracts\BeforeModelMiddleware;
use Cortex\Agents\Contracts\BeforePromptMiddleware;

abstract class AbstractAgentBuilder implements AgentBuilder
{
    public function name(): ?string
    {
        return null;
    }

    public function description(): ?string
    {
        return null;
    }

    public function llm(): LLM|string|null
    {
        return null;
    }

    /**
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|class-string<\Cortex\LLM\Contracts\Tool>>
     */
    public function tools(): array|ToolKit
    {
        return [];
    }

    public function toolChoice(): ToolChoice|string
    {
        return ToolChoice::Auto;
    }

    public function output(): ObjectSchema|array|string|null
    {
        return null;
    }

    public function outputMode(): StructuredOutputMode
    {
        return StructuredOutputMode::Auto;
    }

    public function memoryStore(): ?Store
    {
        return null;
    }

    public function maxSteps(): int
    {
        return 5;
    }

    public function strict(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function initialPromptVariables(): array
    {
        return [];
    }

    /**
     * @return array<int, BeforePromptMiddleware|BeforeModelMiddleware|AfterModelMiddleware>
     */
    public function middleware(): array
    {
        return [];
    }

    public function build(): Agent
    {
        return new Agent(
            id: $this->id(),
            prompt: $this->prompt(),
            llm: $this->llm(),
            name: $this->name(),
            description: $this->description(),
            tools: $this->tools(),
            toolChoice: $this->toolChoice(),
            output: $this->output(),
            outputMode: $this->outputMode(),
            memoryStore: $this->memoryStore(),
            initialPromptVariables: $this->initialPromptVariables(),
            maxSteps: $this->maxSteps(),
            strict: $this->strict(),
            middleware: $this->middleware(),
        );
    }

    /**
     * Convenience method to make an agent instance using the methods defined in this class.
     *
     * @param array<string, mixed> $parameters
     */
    public static function make(array $parameters = []): Agent
    {
        $builder = app(static::class, $parameters);

        return $builder->build();
    }

    /**
     * Convenience method to invoke the built agent instance..
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Data\Messages\UserMessage|array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string $messages
     * @param array<string, mixed> $input
     */
    public function invoke(
        MessageCollection|UserMessage|array|string $messages = [],
        array $input = [],
        ?RuntimeConfig $config = null,
    ): ChatResult {
        return $this->build()->invoke($messages, $input, $config);
    }

    /**
     * Convenience method to stream from the built agent instance.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Data\Messages\UserMessage|array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string $messages
     * @param array<string, mixed> $input
     */
    public function stream(
        MessageCollection|UserMessage|array|string $messages = [],
        array $input = [],
        ?RuntimeConfig $config = null,
    ): ChatStreamResult {
        return $this->build()->stream($messages, $input, $config);
    }
}
