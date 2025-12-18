<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Chat\Concerns;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Data\ToolCallCollection;
use OpenAI\Responses\Chat\CreateResponseToolCall;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat */
trait MapsToolCalls
{
    /**
     * Map the OpenAIChat tool calls to a ToolCallCollection.
     *
     * @param array<int, \OpenAI\Responses\Chat\CreateResponseToolCall> $toolCalls
     */
    protected function mapToolCalls(array $toolCalls): ?ToolCallCollection
    {
        if ($toolCalls === []) {
            return null;
        }

        return new ToolCallCollection(
            collect($toolCalls)
                ->map(fn(CreateResponseToolCall $toolCall): ToolCall => new ToolCall(
                    $toolCall->id,
                    new FunctionCall(
                        $toolCall->function->name,
                        json_decode($toolCall->function->arguments, true, flags: JSON_THROW_ON_ERROR),
                    ),
                ))
                ->values()
                ->all(),
        );
    }
}
