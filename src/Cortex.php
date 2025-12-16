<?php

declare(strict_types=1);

namespace Cortex;

use Closure;
use Cortex\Facades\LLM;
use Cortex\Agents\Agent;
use Cortex\Support\Utils;
use Cortex\Prompts\Prompt;
use Cortex\Facades\Embeddings;
use Cortex\Facades\AgentRegistry;
use Cortex\Prompts\Contracts\PromptBuilder;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Embeddings\Contracts\Embeddings as EmbeddingsContract;

class Cortex
{
    /**
     * Create a prompt builder or factory.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string|null $messages
     *
     * @return ($messages is null ? \Cortex\Prompts\Prompt : ($messages is string ? \Cortex\Prompts\Builders\TextPromptBuilder|\Cortex\Prompts\Contracts\PromptTemplate : \Cortex\Prompts\Builders\ChatPromptBuilder))
     */
    public static function prompt(
        MessageCollection|array|string|null $messages = null,
    ): Prompt|PromptBuilder|PromptTemplate {
        if (func_num_args() === 0) {
            return new Prompt();
        }

        if (is_string($messages)) {
            if (Utils::isPromptShortcut($messages)) {
                ['factory' => $factory, 'driver' => $driver] = Utils::splitPromptShortcut($messages);

                return Prompt::factory($driver)->make($factory);
            }

            return Prompt::builder('text')->text($messages);
        }

        return Prompt::builder('chat')->messages($messages);
    }

    /**
     * Create an LLM instance.
     */
    public static function llm(?string $provider = null, Closure|string|null $model = null): LLMContract
    {
        // Check if shortcut string is provided
        if ($provider !== null && Utils::isLLMShortcut($provider)) {
            $llm = Utils::llm($provider);
        } else {
            $llm = LLM::provider($provider);
        }

        if ($model instanceof Closure) {
            $llm = $model($llm);
        } elseif (is_string($model)) {
            $llm->withModel($model);
        }

        return $llm;
    }

    /**
     * Get an agent instance from the registry by name.
     *
     * @return ($name is null ? \Cortex\Agents\Prebuilt\GenericAgentBuilder : \Cortex\Agents\Agent)
     */
    public static function agent(?string $name = null): Agent|GenericAgentBuilder
    {
        return $name === null
            ? new GenericAgentBuilder()
            : AgentRegistry::get($name);
    }

    /**
     * Register an agent instance or class.
     *
     * @param \Cortex\Agents\Agent|class-string<\Cortex\Agents\AbstractAgentBuilder> $agent
     */
    public static function registerAgent(Agent|string $agent, ?string $nameOverride = null): void
    {
        AgentRegistry::register($agent, $nameOverride);
    }

    /**
     * Create an embeddings instance.
     */
    public static function embeddings(?string $driver = null, Closure|string|null $model = null): EmbeddingsContract
    {
        $embeddings = Embeddings::driver($driver);

        if ($model instanceof Closure) {
            $embeddings = $model($embeddings);
        } elseif (is_string($model)) {
            $embeddings->withModel($model);
        }

        return $embeddings;
    }
}
