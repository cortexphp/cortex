<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

use Closure;
use Cortex\Pipeline;
use Cortex\LLM\Contracts\LLM;
use Illuminate\Support\Collection;

interface PromptTemplate
{
    /**
     * Format the prompt template with the given variables.
     *
     * @param array<string, mixed>|null $variables
     */
    public function format(?array $variables = null): mixed;

    /**
     * Get the variables that the prompt template expects.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function variables(): Collection;

    /**
     * Convenience method to pipe the prompt template to an LLM.
     */
    public function llm(LLM|string|null $provider = null, Closure|string|null $model = null): Pipeline;
}
