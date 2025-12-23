<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use Cortex\LLM\Data\Usage;
use Cortex\SDK\Anthropic\Data\Messages\Usage as UsageResponse;

/** @mixin \Cortex\LLM\Drivers\Anthropic\AnthropicChat */
trait MapsUsage
{
    protected function mapUsage(UsageResponse $usage): Usage
    {
        return new Usage(
            promptTokens: $usage->inputTokens,
            completionTokens: $usage->outputTokens,
            cachedTokens: $usage->cacheCreationInputTokens,
            inputCost: $this->modelProvider->inputCostForTokens($this->model, $usage->inputTokens),
            outputCost: $this->modelProvider->outputCostForTokens($this->model, $usage->outputTokens),
        );
    }
}
