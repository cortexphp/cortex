<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

interface Content
{
    /**
     * Get the variables that can be replaced in the content.
     *
     * @return array<int, string>
     */
    public function variables(): array;

    /**
     * Replace the variables in the content.
     *
     * @param array<string, mixed> $variables
     */
    public function replaceVariables(array $variables): self;
}
