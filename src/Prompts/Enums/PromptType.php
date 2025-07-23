<?php

declare(strict_types=1);

namespace Cortex\Prompts\Enums;

use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Builders\TextPromptBuilder;

enum PromptType: string
{
    case Chat = 'chat';
    case Text = 'text';

    public function builder(): ChatPromptBuilder|TextPromptBuilder
    {
        return match ($this) {
            self::Chat => new ChatPromptBuilder(),
            self::Text => new TextPromptBuilder(),
        };
    }
}
