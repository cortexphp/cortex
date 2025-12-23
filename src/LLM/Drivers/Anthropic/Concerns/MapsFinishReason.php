<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use Cortex\LLM\Enums\FinishReason;

/** @mixin \Cortex\LLM\Drivers\Anthropic\AnthropicChat */
trait MapsFinishReason
{
    protected function mapFinishReason(?string $finishReason): ?FinishReason
    {
        if ($finishReason === null) {
            return null;
        }

        return match ($finishReason) {
            'end_turn' => FinishReason::Stop,
            'max_tokens' => FinishReason::Length,
            'stop_sequence' => FinishReason::StopSequence,
            'tool_use' => FinishReason::ToolCalls,
            default => FinishReason::Unknown,
        };
    }
}
