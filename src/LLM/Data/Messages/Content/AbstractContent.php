<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Cortex\LLM\Contracts\Content;
use Cortex\Prompts\Compilers\TextCompiler;
use Cortex\Prompts\Contracts\PromptCompiler;

abstract class AbstractContent implements Content
{
    protected ?PromptCompiler $compiler = null;

    /**
     * Get the variables that the content expects.
     *
     * @return array<array-key, string>
     */
    public function variables(): array
    {
        return [];
    }

    /**
     * Replace the variables in the content.
     *
     * @param array<string, mixed> $variables
     */
    public function replaceVariables(array $variables): static
    {
        return $this;
    }

    public function withCompiler(PromptCompiler $compiler): static
    {
        $this->compiler = $compiler;

        return $this;
    }

    public function getCompiler(): PromptCompiler
    {
        return $this->compiler ?? self::defaultCompiler();
    }

    public static function defaultCompiler(): PromptCompiler
    {
        return new TextCompiler();
    }
}
