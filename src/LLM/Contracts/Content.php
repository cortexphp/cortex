<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

use Cortex\Prompts\Contracts\PromptCompiler;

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
    public function replaceVariables(array $variables): static;

    /**
     * Set the compiler for the content.
     */
    public function withCompiler(PromptCompiler $compiler): static;
}
