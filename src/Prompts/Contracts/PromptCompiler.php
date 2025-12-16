<?php

declare(strict_types=1);

namespace Cortex\Prompts\Contracts;

interface PromptCompiler
{
    /**
     * @param array<string, mixed> $variables
     */
    public function compile(string $input, array $variables): string;

    /**
     * @return array<int, string>
     */
    public function variables(string $input): array;
}
