<?php

declare(strict_types=1);

namespace Cortex\Tasks\Enums;

enum StructuredOutputMode: string
{
    /**
     * Automatically determine the best way to ensure the output is as per the required schema.
     * Order of preference:
     * 1. LLM's native structured output capabilities.
     * 2. Force JSON output and prompt the LLM to ensure the output is as per the required schema.
     * 3. Use the tool mechanism to ensure the output is as per the required schema.
     */
    case Auto = 'auto';

    /**
     * Force the LLM to return JSON output, whilst also ensuring the output is as per the required schema.
     * Using the system prompt, to ensure the required schema is adhered to.
     */
    case Json = 'json';

    /**
     * Use the tool mechanism to ensure the output is as per the required schema.
     * Note: All other tools will be ignored.
     */
    case Tool = 'tool';
}
