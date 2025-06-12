<?php

declare(strict_types=1);

namespace Cortex;

use Cortex\Facades\LLM;
use Cortex\Facades\Embeddings;
use Cortex\Tasks\Enums\TaskType;
use Cortex\Tasks\Builders\TextTaskBuilder;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Tasks\Builders\StructuredTaskBuilder;
use Cortex\Embeddings\Contracts\Embeddings as EmbeddingsContract;

class Cortex
{
    /**
     * Create a chat prompt builder.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message>|string $messages
     */
    public static function prompt(
        MessageCollection|array|string|null $messages,
    ): ChatPromptBuilder {
        $builder = new ChatPromptBuilder();

        if ($messages !== null) {
            $builder->messages($messages);
        }

        return $builder;
    }

    /**
     * Create an LLM instance.
     */
    public static function llm(?string $provider = null, ?string $model = null): LLMContract
    {
        $llm = LLM::provider($provider);

        if ($model !== null) {
            $llm->withModel($model);
        }

        return $llm;
    }

    public static function embeddings(?string $driver = null): EmbeddingsContract
    {
        return Embeddings::driver($driver);
    }

    /**
     * Create a new task builder with the given name and type.
     */
    public static function task(
        ?string $name = null,
        TaskType $type = TaskType::Text,
    ): TextTaskBuilder|StructuredTaskBuilder {
        $builder = $type->builder();

        if ($name !== null) {
            $builder->name($name);
        }

        return $builder;
    }
}
