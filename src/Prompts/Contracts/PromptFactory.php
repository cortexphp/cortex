<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

interface PromptFactory
{
    public function make(string $name, array $config = []): PromptTemplate;
}
