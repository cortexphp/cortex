<?php

declare(strict_types=1);

namespace Cortex\Prompts\Compilers;

use Cortex\Prompts\Contracts\PromptCompiler;

class TextCompiler implements PromptCompiler
{
    protected const string VARIABLE_REGEX = '/\{(\w+)\}/';

    /**
     * Compile the input string with the given variables.
     *
     * @param array<string, mixed> $variables
     */
    public function compile(string $input, array $variables): string
    {
        return preg_replace_callback(
            self::VARIABLE_REGEX,
            fn(array $matches) => $variables[$matches[1]] ?? $matches[0],
            $input,
        );
    }

    /**
     * Get the variables from the input string.
     *
     * @return array<int, string>
     */
    public function variables(string $input): array
    {
        preg_match_all(self::VARIABLE_REGEX, $input, $matches);

        // @phpstan-ignore nullCoalesce.offset
        $variables = $matches[1] ?? [];

        return array_values(array_unique($variables));
    }
}
