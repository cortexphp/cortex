<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Cortex\LLM\Enums\ToolChoice;

readonly class ToolConfig
{
    /**
     * @param array<int, \Cortex\LLM\Contracts\Tool> $tools
     */
    public function __construct(
        public array $tools,
        public ToolChoice|string $toolChoice = ToolChoice::Auto,
        public bool $allowParallelToolCalls = true,
    ) {}
}
