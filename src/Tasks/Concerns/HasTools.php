<?php

declare(strict_types=1);

namespace Cortex\Tasks\Concerns;

use Cortex\Support\Utils;
use Illuminate\Support\Collection;

/** @mixin \Cortex\Contracts\Task */
trait HasTools
{
    /**
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>
     */
    public function tools(): array
    {
        return [];
    }

    /**
     * Get the tools for the task.
     *
     * @return \Illuminate\Support\Collection<int, \Cortex\LLM\Contracts\Tool>
     */
    public function getTools(): Collection
    {
        return Utils::toToolCollection($this->tools());
    }
}
