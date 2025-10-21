<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Chat\Concerns;

use Cortex\LLM\Data\Usage;
use OpenAI\Responses\Chat\CreateResponseUsage;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat */
trait MapsUsage
{
    /**
     * Map the OpenAIChat usage response to a Usage object.
     */
    protected function mapUsage(?CreateResponseUsage $usage): ?Usage
    {
        if ($usage === null) {
            return null;
        }

        return new Usage(
            promptTokens: $usage->promptTokens,
            completionTokens: $usage->completionTokens,
            cachedTokens: $usage->promptTokensDetails?->cachedTokens,
            totalTokens: $usage->totalTokens,
            inputCost: $this->modelProvider->inputCostForTokens($this->model, $usage->promptTokens),
            outputCost: $this->modelProvider->outputCostForTokens($this->model, $usage->completionTokens),
        );
    }
}
