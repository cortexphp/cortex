<?php

declare(strict_types=1);

namespace Cortex\Tasks\Contracts;

interface TaskBuilder
{
    /**
     * Build the task.
     */
    public function build(): Task;
}
