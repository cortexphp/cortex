<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

enum LLMDriver: string
{
    /**
     * For OpenAI directly or any OpenAI compatible (Chat Completions) API.
     */
    case OpenAI = 'openai';

    /**
     * For OpenAI Responses API.
     */
    case OpenAIResponses = 'openai_responses';

    /**
     * For Anthropic Messages API.
     */
    case Anthropic = 'anthropic';
}
