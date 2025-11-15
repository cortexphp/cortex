<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Pipeline;
use Cortex\Agents\Data\Step;
use Cortex\LLM\Data\ToolCall;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;

class HandleToolCalls implements Pipeable
{
    use CanPipe;

    protected int $currentStep = 0;

    /**
     * @param Collection<int, \Cortex\LLM\Contracts\Tool> $tools
     */
    public function __construct(
        protected Collection $tools,
        protected ChatMemory $memory,
        protected Pipeline $executionPipeline,
        protected int $maxSteps,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $generation = $this->getGeneration($payload);

        while ($generation?->message?->hasToolCalls() && $this->currentStep++ < $this->maxSteps) {
            // Get current steps and determine which step we're processing
            $steps = $config->context->getSteps();
            $currentStepIndex = count($steps) - 1;

            // Update the current step to indicate it had tool calls
            // if ($currentStepIndex >= 0 && isset($steps[$currentStepIndex])) {
            //     $toolCalls = $generation->message->toolCalls;

            //     $steps[$currentStepIndex] = array_merge($steps[$currentStepIndex], [
            //         'has_tool_calls' => true,
            //         'tool_calls' => $toolCalls,
            //     ]);
            //     $config->context->set('steps', $steps);
            // }

            $config->context->getCurrentStep()->setToolCalls($generation->message->toolCalls);

            // Get the results of the tool calls, represented as tool messages.
            $toolMessages = $generation->message->toolCalls->invokeAsToolMessages($this->tools);

            // If there are any tool messages, add them to the memory.
            // And send them to the execution pipeline to get a new generation.
            if ($toolMessages->isNotEmpty()) {
                // @phpstan-ignore argument.type
                $toolMessages->each(fn(ToolMessage $message) => $this->memory->addMessage($message));

                // Track the next step before making the LLM call
                // $steps = $config->context->get('steps', []); // Refresh steps array
                // $nextStepNumber = count($steps) + 1;
                // $steps[] = [
                //     'step' => $nextStepNumber,
                //     'max_steps' => $this->maxSteps,
                //     'has_tool_calls' => false,
                //     'tool_calls' => new ToolCallCollection(),
                // ];
                // $config->context->set('steps', $steps);
                // $config->context->set('current_step', $nextStepNumber);

                $config->context->addStep(
                    new Step(
                        number: $config->context->getCurrentStep()->number + 1,
                        toolCalls: new ToolCallCollection(),
                    )
                );

                // Send the tool messages to the execution pipeline to get a new generation.
                $payload = $this->executionPipeline->invoke([
                    'messages' => $this->memory->getMessages(),
                    ...$this->memory->getVariables(),
                ], $config);

                // Update the generation so that the loop can check the new generation for tool calls.
                $generation = $this->getGeneration($payload);
            }
        }

        // Update the final step if it doesn't have tool calls (marking completion)
        if ($generation !== null) {
            $steps = $config->context->get('steps', []);
            $currentStepIndex = count($steps) - 1;
            if ($currentStepIndex >= 0 && isset($steps[$currentStepIndex])) {
                // Ensure the final step is marked as complete (no tool calls means final response)
                if (!isset($steps[$currentStepIndex]['has_tool_calls'])) {
                    $steps[$currentStepIndex]['has_tool_calls'] = false;
                    $steps[$currentStepIndex]['tool_calls'] = new ToolCallCollection();
                }
                $config->context->set('steps', $steps);
            }
        }

        return $next($payload, $config);
    }

    /**
     * Get the generation from the payload.
     */
    protected function getGeneration(mixed $payload): ChatGeneration|ChatGenerationChunk|null
    {
        return match (true) {
            $payload instanceof ChatGeneration => $payload,
            // When streaming, only the final chunk will contain the completed tool calls and content.
            $payload instanceof ChatGenerationChunk && $payload->isFinal => $payload,
            $payload instanceof ChatResult => $payload->generation,
            default => null,
        };
    }
}
