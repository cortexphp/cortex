<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

interface PromptBuilder
{
    /**
     * Build the prompt template.
     */
    public function build(): PromptTemplate;
}
