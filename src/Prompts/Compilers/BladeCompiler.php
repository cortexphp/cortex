<?php

declare(strict_types=1);

namespace Cortex\Prompts\Compilers;

use Illuminate\Support\Facades\Blade;
use Cortex\Prompts\Contracts\PromptCompiler;

class BladeCompiler implements PromptCompiler
{
    protected const string BLADE_VARIABLE_REGEX = '/\{\{\s*\$(\w+)\s*\}\}/';

    /**
     * @param array<string, mixed> $variables
     */
    public function compile(string $input, array $variables): string
    {
        return Blade::render($input, $variables);
    }

    /**
     * @return array<int, string>
     */
    public function variables(string $input): array
    {
        preg_match_all(self::BLADE_VARIABLE_REGEX, $input, $matches);

        // @phpstan-ignore nullCoalesce.offset
        $variables = $matches[1] ?? [];

        return array_values(array_unique($variables));
    }
}
