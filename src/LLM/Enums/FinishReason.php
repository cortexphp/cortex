<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

enum FinishReason: string
{
    case Stop = 'stop';
    case Length = 'length';
    case ContentFilter = 'content_filter';
    case ToolCalls = 'tool_calls';
    case Error = 'error';
    case StopSequence = 'stop_sequence';
    case Unknown = 'unknown';
}
