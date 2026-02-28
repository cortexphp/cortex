<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Cortex\Events\ToolCallEnd;
use Cortex\LLM\Contracts\Tool;
use Cortex\Events\ToolCallStart;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\Messages\MessageCollection;

/**
 * @extends Collection<int, ToolCall>
 */
class ToolCallCollection extends Collection
{
    public function findByName(string $name): ?ToolCall
    {
        return $this->first(fn(ToolCall $call): bool => $call->function->name === $name);
    }

    /**
     * Invoke a given tool with the arguments of the tool call and return as tool messages.
     *
     * @param \Illuminate\Support\Collection<int, \Cortex\LLM\Contracts\Tool> $availableTools
     *
     * @return \Cortex\LLM\Data\Messages\MessageCollection<int, \Cortex\LLM\Data\Messages\ToolMessage>
     */
    public function invokeAsToolMessages(Collection $availableTools, ?RuntimeConfig $config = null): MessageCollection
    {
        /** @var \Cortex\LLM\Data\Messages\MessageCollection<int, \Cortex\LLM\Data\Messages\ToolMessage> $messages */
        $messages = $this->map(function (ToolCall $toolCall) use ($availableTools, $config) {
            $matchingTool = $availableTools->first(
                fn(Tool $tool): bool => $tool->name() === $toolCall->function->name,
            );

            if ($matchingTool === null) {
                // If we didn't find a matching tool, and there is only one tool and
                // one tool call, we will assume it's the correct tool.
                if ($availableTools->hasSole() && $this->hasSole()) {
                    /** @var \Cortex\LLM\Contracts\Tool $matchingTool */
                    $matchingTool = $availableTools->first();
                } else {
                    // No matching tool found
                    return null;
                }
            }

            $config->dispatchEvent(new ToolCallStart($toolCall, $config));
            $toolMessage = $matchingTool->invokeAsToolMessage($toolCall, $config);
            $config->dispatchEvent(new ToolCallEnd($toolMessage, $config));

            return $toolMessage;
        })
            ->filter()
            ->values()
            ->all();

        // @phpstan-ignore return.type
        return new MessageCollection($messages);
    }
}
