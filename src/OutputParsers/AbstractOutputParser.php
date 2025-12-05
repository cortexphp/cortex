<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Closure;
use Throwable;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Contracts\OutputParser;
use Cortex\Events\OutputParserEnd;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Events\OutputParserError;
use Cortex\Events\OutputParserStart;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Exceptions\PipelineException;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Support\Traits\DispatchesEvents;
use Cortex\Exceptions\OutputParserException;
use Cortex\Events\Contracts\OutputParserEvent;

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

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        if ($config->streaming) {
            $config->stream->push(new ChatGenerationChunk(ChunkType::OutputParserStart));
        } else {
            $this->dispatchEvent(new OutputParserStart($this, $payload));
        }

        try {
            $parsed = match (true) {
                is_string($payload) => $this->parse($payload),
                $payload instanceof ChatGeneration, $payload instanceof ChatGenerationChunk => $this->parse($payload),
                $payload instanceof ChatResult => $this->parse($payload->generation),
                $payload instanceof ChatStreamResult => $this->handleChatStreamResult($payload, $config, $next),
                default => throw new PipelineException('Invalid input'),
            };
        } catch (Throwable $e) {
            $this->dispatchEvent(new OutputParserError($this, $payload, $e));

            throw $e;
        }

        if ($config->streaming) {
            $config->stream->push(
                new ChatGenerationChunk(ChunkType::OutputParserEnd, metadata: [
                    'parsed' => $parsed,
                ]),
            );
        } else {
            $this->dispatchEvent(new OutputParserEnd($this, $parsed));
        }

        return $next($parsed, $config);
    }

    protected function handleChatStreamResult(ChatStreamResult $result, RuntimeConfig $config, Closure $next): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($result, $config, $next) {
            foreach ($result as $chunk) {
                try {
                    $parsed = $this->parse($chunk);

                    yield $next($parsed, $config);
                } catch (OutputParserException) {
                    // Ignore any parsing errors and continue
                }
            }
        });
    }

    /**
     * Check if an event belongs to this output parser instance.
     */
    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $event instanceof OutputParserEvent && $event->outputParser === $this;
    }

    /**
     * Register a listener for when this output parser starts.
     */
    public function onStart(callable $listener): self
    {
        return $this->on(OutputParserStart::class, $listener);
    }

    /**
     * Register a listener for when this output parser ends.
     */
    public function onEnd(callable $listener): self
    {
        return $this->on(OutputParserEnd::class, $listener);
    }

    /**
     * Register a listener for when this output parser errors.
     */
    public function onError(callable $listener): self
    {
        return $this->on(OutputParserError::class, $listener);
    }
}
