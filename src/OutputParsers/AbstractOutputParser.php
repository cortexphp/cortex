<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Closure;
use Throwable;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\OutputParser;
use Cortex\Events\OutputParserEnd;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Pipeline\RuntimeContext;
use Cortex\Events\OutputParserError;
use Cortex\Events\OutputParserStart;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Exceptions\PipelineException;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Support\Traits\DispatchesEvents;
use Cortex\Exceptions\OutputParserException;

abstract class AbstractOutputParser implements OutputParser
{
    use CanPipe;
    use DispatchesEvents;

    /**
     * The format instructions to use in the prompt when parsing the output.
     */
    protected ?string $formatInstructions = null;

    /**
     * Get the format instructions to use in the prompt.
     */
    public function formatInstructions(): ?string
    {
        return $this->formatInstructions;
    }

    /**
     * Set the format instructions to use in the prompt.
     */
    public function withFormatInstructions(string $formatInstructions): self
    {
        $this->formatInstructions = $formatInstructions;

        return $this;
    }

    public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
    {
        $this->dispatchEvent(new OutputParserStart($this, $payload));

        try {
            $parsed = match (true) {
                is_string($payload) => $this->parse($payload),
                $payload instanceof ChatGeneration, $payload instanceof ChatGenerationChunk => $this->parse($payload),
                $payload instanceof ChatResult => $this->parse($payload->generation),
                $payload instanceof ChatStreamResult => $this->handleChatStreamResult($payload, $context, $next),
                default => throw new PipelineException('Invalid input'),
            };
        } catch (Throwable $e) {
            $this->dispatchEvent(new OutputParserError($this, $payload, $e));

            throw $e;
        }

        $this->dispatchEvent(new OutputParserEnd($this, $parsed));

        return $next($parsed, $context);
    }

    protected function handleChatStreamResult(ChatStreamResult $result, RuntimeContext $context, Closure $next): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($result, $context, $next) {
            foreach ($result as $chunk) {
                try {
                    $parsed = $this->parse($chunk);

                    yield $next($parsed, $context);
                } catch (OutputParserException) {
                    // Ignore any parsing errors and continue
                }
            }
        });
    }
}
