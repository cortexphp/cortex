<?php

declare(strict_types=1);

namespace Cortex\Prompts\Enums;

use Cortex\Prompts\Contracts\PromptBuilder;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Builders\TextPromptBuilder;

enum PromptType: string
{
    case Chat = 'chat';
    case Text = 'text';

    /**
     * Get the prompt builder for the given type.
     *
     * @return ($this is \Cortex\Prompts\Enums\PromptType::Chat ? \Cortex\Prompts\Builders\ChatPromptBuilder : \Cortex\Prompts\Builders\TextPromptBuilder)
     */
    public function builder(): PromptBuilder
    {
        return match ($this) {
            self::Chat => new ChatPromptBuilder(),
            self::Text => new TextPromptBuilder(),
        };
    }
}
