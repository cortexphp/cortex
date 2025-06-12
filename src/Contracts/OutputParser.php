<?php

declare(strict_types=1);

namespace Cortex\Contracts;

use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;

interface OutputParser extends Pipeable
{
    /**
     * Parse the output of a model.
     */
    public function parse(ChatGeneration|ChatGenerationChunk|string $output): mixed;

    /**
     * Format instructions for the output parser.
     */
    public function formatInstructions(): ?string;
}
