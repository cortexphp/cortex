<?php

declare(strict_types=1);

namespace Cortex\Support;

use Closure;
use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\Prompts\Prompt;
use Cortex\LLM\Contracts\LLM;
use Cortex\Tools\ClosureTool;
use Cortex\Prompts\Contracts\PromptBuilder;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;

/**
 * Helper function to create a chat prompt builder.
 *
 * @param MessageCollection|array<int, \Cortex\LLM\Contracts\Message>|string|null $messages
 *
 * @return ($messages is null ? \Cortex\Prompts\Prompt : ($messages is string ? \Cortex\Prompts\Builders\TextPromptBuilder : \Cortex\Prompts\Builders\ChatPromptBuilder))
 */
function prompt(MessageCollection|array|string|null $messages): Prompt|PromptBuilder
{
    return Cortex::prompt($messages);
}

/**
 * Helper function to create an LLM instance.
 */
function llm(?string $provider = null, Closure|string|null $model = null): LLM
{
    return Cortex::llm($provider, $model);
}

/**
 * Helper function to get an agent instance from the registry.
 *
 * @return ($name is null ? \Cortex\Agents\Prebuilt\GenericAgentBuilder : \Cortex\Agents\Agent)
 */
function agent(?string $name = null): Agent|GenericAgentBuilder
{
    return Cortex::agent($name);
}

/**
 * Helper function to create a closure tool with a name and optional description.
 */
function tool(string $name, string $description, Closure $closure): ClosureTool
{
    return new ClosureTool($closure, $name, $description);
}
