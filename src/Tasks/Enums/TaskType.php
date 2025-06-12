<?php

declare(strict_types=1);

namespace Cortex\Tasks\Enums;

use Cortex\Tasks\Builders\TextTaskBuilder;
use Cortex\Tasks\Builders\StructuredTaskBuilder;

enum TaskType: string
{
    case Text = 'text';
    case Structured = 'structured';

    public function builder(): TextTaskBuilder|StructuredTaskBuilder
    {
        return match ($this) {
            self::Text => new TextTaskBuilder(),
            self::Structured => new StructuredTaskBuilder(),
        };
    }
}
