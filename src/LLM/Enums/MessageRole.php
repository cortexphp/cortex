<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

enum MessageRole: string
{
    case System = 'system';
    case Developer = 'developer';
    case User = 'user';
    case Assistant = 'assistant';
    case Tool = 'tool';
}
