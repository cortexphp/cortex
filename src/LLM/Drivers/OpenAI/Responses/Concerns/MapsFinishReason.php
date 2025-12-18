<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use Cortex\LLM\Enums\FinishReason;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsFinishReason
{
    /**
     * Map the OpenAI Responses finish reason to a FinishReason object.
     */
    protected static function mapFinishReason(?string $finishReason): ?FinishReason
    {
        if (in_array($finishReason, [null, 'in_progress', 'incomplete'], true)) {
            return null;
        }

        return match ($finishReason) {
            'completed' => FinishReason::Stop,
            'failed' => FinishReason::Error,
            default => FinishReason::Unknown,
        };
    }
}
