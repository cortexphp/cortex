<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Content;

use Cortex\LLM\Contracts\Content;

abstract readonly class AbstractContent implements Content
{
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
    public function replaceVariables(array $variables): self
    {
        return $this;
    }
}
