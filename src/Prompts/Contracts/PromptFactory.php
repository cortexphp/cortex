<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

interface PromptFactory
{
    public function create(string $id): PromptTemplate;
}
