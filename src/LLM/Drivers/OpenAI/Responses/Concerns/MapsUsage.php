<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use Cortex\LLM\Data\Usage;
use Cortex\SDK\OpenAI\Data\Responses\Usage as UsageResponse;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsUsage
{
    /**
     * Map the OpenAI Responses SDK usage to a Usage object.
     */
    protected function mapUsage(?UsageResponse $usage): ?Usage
    {
        if ($usage === null) {
            return null;
        }

        return new Usage(
            promptTokens: $usage->inputTokens,
            completionTokens: $usage->outputTokens,
            cachedTokens: $usage->inputTokensDetails['cached_tokens'] ?? 0,
            reasoningTokens: $usage->outputTokensDetails['reasoning_tokens'] ?? 0,
            totalTokens: $usage->totalTokens,
            inputCost: $this->modelProvider->inputCostForTokens($this->model, $usage->inputTokens),
            outputCost: $this->modelProvider->outputCostForTokens($this->model, $usage->outputTokens),
        );
    }
}
