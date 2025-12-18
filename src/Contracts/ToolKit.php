<?php

declare(strict_types=1);

namespace Cortex\Contracts;

interface ToolKit
{
    /**
     * @return array<array-key, \Cortex\LLM\Contracts\Tool>
     */
    public function getTools(): array;
}
