<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use Cortex\LLM\Data\Usage;
use OpenAI\Responses\Responses\CreateResponseUsage;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsUsage
{
    /**
     * Map the OpenAI Responses usage response to a Usage object.
     */
    protected function mapUsage(?CreateResponseUsage $usage): ?Usage
    {
        if ($usage === null) {
            return null;
        }

        return new Usage(
            promptTokens: $usage->inputTokens,
            completionTokens: $usage->outputTokens,
            cachedTokens: $usage->inputTokensDetails?->cachedTokens,
            reasoningTokens: $usage->outputTokensDetails?->reasoningTokens,
            totalTokens: $usage->totalTokens,
            inputCost: $this->modelProvider->inputCostForTokens($this->model, $usage->inputTokens),
            outputCost: $this->modelProvider->outputCostForTokens($this->model, $usage->outputTokens),
        );
    }
}
