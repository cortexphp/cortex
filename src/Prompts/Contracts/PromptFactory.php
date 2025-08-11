<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

interface PromptFactory
{
    /**
     * Make a prompt template from the given name and options.
     *
     * @param array<string, mixed> $options
     */
    public function make(string $name, array $options = []): PromptTemplate;
}
