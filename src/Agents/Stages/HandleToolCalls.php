<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;

class HandleToolCalls implements Pipeable
{
    use CanPipe;

    protected int $currentStep = 0;

    /**
     * @param Collection<int, \Cortex\LLM\Contracts\Tool> $tools
     * @param array<\Cortex\Contracts\Pipeable|\Closure> $executionStages
     */
    public function __construct(
        protected Collection $tools,
        protected ChatMemory $memory,
        protected array $executionStages,
        protected int $maxSteps,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $generation = $this->getGeneration($payload);

        while ($generation?->message?->hasToolCalls() && $this->currentStep++ < $this->maxSteps) {
            // Get the results of the tool calls, represented as tool messages.
            $toolMessages = $generation->message->toolCalls->invokeAsToolMessages($this->tools);

            // If there are any tool messages, add them to the memory.
            // And send them to the execution pipeline to get a new generation.
            if ($toolMessages->isNotEmpty()) {
                // @phpstan-ignore argument.type
                $toolMessages->each(fn(ToolMessage $message) => $this->memory->addMessage($message));

                // Track the next step before making the LLM call
                $config->context->addNextStep();

                // Send the tool messages to the execution stages to get a new generation.
                // Create a temporary pipeline from the execution stages.
                // Since this is a new Pipeline instance, its Pipeline events won't trigger
                // the main pipeline's callbacks due to eventBelongsToThisInstance filtering.
                $nestedPipeline = new Pipeline(...$this->executionStages);

                // Enable streaming on the nested pipeline if the config has streaming enabled
                if ($config->streaming) {
                    $nestedPipeline->enableStreaming();
                }

                $payload = $nestedPipeline->invoke([
                    'messages' => $this->memory->getMessages(),
                    ...$this->memory->getVariables(),
                ], $config);

                // If the payload is a stream result, append any stream buffer chunks
                // (like StepStart/StepEnd) that were pushed during the nested pipeline execution
                if ($payload instanceof ChatStreamResult) {
                    $payload = $payload->appendStreamBuffer($config);
                }

                // Update the generation so that the loop can check the new generation for tool calls.
                $generation = $this->getGeneration($payload);
            }
        }

        // The final step is already properly set - no need to update it
        // If it has tool calls, they were set in the while loop
        // If it doesn't have tool calls, it was initialized with an empty ToolCallCollection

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
