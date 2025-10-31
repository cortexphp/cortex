<?php

declare(strict_types=1);

namespace Cortex\Agents;

use Cortex\Agents\Agent;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\Agents\Contracts\Agent as AgentContract;

abstract class AbstractAgent implements AgentContract
{
    public function llm(): ?LLM
    {
        return null;
    }

    public function tools(): array
    {
        return [];
    }

    public function output(): ObjectSchema|string|null
    {
        return null;
    }

    public function maxSteps(): int
    {
        return 5;
    }

    public function strict(): bool
    {
        return false;
    }

    public function initialPromptVariables(): array
    {
        return [];
    }

    /**
     * Build the agent instance using the methods defined in this class.
     */
    public static function make(array $parameters = []): Agent
    {
        $builder = app(static::class, $parameters);

        return new Agent(
            name: $builder->name(),
            prompt: $builder->prompt(),
            llm: $builder->llm(),
            tools: $builder->tools(),
            output: $builder->output(),
            initialPromptVariables: $builder->initialPromptVariables(),
            maxSteps: $builder->maxSteps(),
            strict: $builder->strict(),
        );
    }

    /**
     * Convenience method to invoke the built agent instance..
     *
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     */
    public static function invoke(array $messages = [], array $input = []): ChatResult
    {
        return static::make()->invoke($messages, $input);
    }

    /**
     * Convenience method to stream from the built agent instance.
     *
     * @param array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $input
     */
    public static function stream(array $messages = [], array $input = []): ChatStreamResult
    {
        return static::make()->stream($messages, $input);
    }
}
