<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Cortex\Facades\PromptFactory;
use Cortex\Prompts\Enums\PromptType;
use Cortex\Prompts\Contracts\PromptBuilder;
use Cortex\Prompts\Contracts\PromptFactory as PromptFactoryContract;

class Prompt
{
    /**
     * Get the prompt builder for the given type.
     *
     * @param value-of<\Cortex\Prompts\Enums\PromptType> $type
     *
     * @return ($type is 'chat' ? \Cortex\Prompts\Builders\ChatPromptBuilder : \Cortex\Prompts\Builders\TextPromptBuilder)
     */
    public static function builder(string $type = 'chat'): PromptBuilder
    {
        return PromptType::from($type)->builder();
    }

    /**
     * Get the prompt factory for the given driver.
     */
    public static function factory(?string $driver = null): PromptFactoryContract
    {
        return PromptFactory::driver($driver);
    }
}
