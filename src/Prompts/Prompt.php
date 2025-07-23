<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Cortex\Facades\PromptFactory;
use Cortex\Prompts\Enums\PromptType;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Builders\TextPromptBuilder;
use Cortex\Prompts\Contracts\PromptFactory as PromptFactoryContract;

class Prompt
{
    /**
     * Get the prompt builder for the given type.
     *
     * @return ($type is \Cortex\Prompts\Enums\PromptType::Chat ? \Cortex\Prompts\Builders\ChatPromptBuilder : \Cortex\Prompts\Builders\TextPromptBuilder)
     */
    public static function builder(PromptType $type = PromptType::Chat): ChatPromptBuilder|TextPromptBuilder
    {
        return $type->builder();
    }

    /**
     * Get the prompt factory for the given driver.
     */
    public static function factory(?string $driver = null): PromptFactoryContract
    {
        return PromptFactory::driver($driver);
    }
}
