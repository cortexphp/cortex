<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

enum ToolChoice: string
{
    /**
     * The model will choose whether to call a tool or not.
     */
    case Auto = 'auto';

    /**
     * The model will always call a tool.
     */
    case Required = 'required';

    /**
     * No tool calls will be made.
     */
    case None = 'none';
}
