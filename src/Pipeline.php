<?php

declare(strict_types=1);

namespace Cortex;

use Closure;
use Throwable;
use Cortex\Events\StageEnd;
use Cortex\Events\StageError;
use Cortex\Events\StageStart;
use Cortex\LLM\Contracts\LLM;
use Cortex\Contracts\Pipeable;
use Cortex\Events\PipelineEnd;
use Cortex\Events\PipelineError;
use Cortex\Events\PipelineStart;
use Cortex\Contracts\OutputParser;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\Events\Contracts\StageEvent;
use Illuminate\Support\Traits\Dumpable;
use Cortex\Events\Contracts\PipelineEvent;
use Cortex\Support\Traits\DispatchesEvents;
use Illuminate\Support\Traits\Conditionable;

class Pipeline implements Pipeable
{
    use Dumpable;
    use Conditionable;
    use DispatchesEvents;

    /**
     * The array of stages.
     *
     * @var array<\Cortex\Contracts\Pipeable|\Closure>
     */
    protected array $stages = [];

    /**
     * The runtime context for this pipeline execution.
     */
    protected ?RuntimeConfig $config = null;

    protected bool $streaming = false;

    /**
     * The exception handler callbacks.
     *
     * @var array<\Closure(\Throwable, \Cortex\Pipeline\RuntimeConfig): mixed>
     */
    protected array $catchCallbacks = [];

    /**
     * The finally callback.
     *
     * @var null|\Closure(\Cortex\Pipeline\RuntimeConfig, mixed, \Cortex\Pipeline): void
     */
    protected ?Closure $finally = null;

    public function __construct(Pipeable|Closure ...$stages)
    {
        $this->stages = $stages;
    }

    /**
     * Add a stage or parallel group to the pipeline.
     *
     * When an array of stages is provided, they will be executed in parallel using amphp.
     * The results of parallel stages will be merged into a single payload.
     *
     * @param \Cortex\Contracts\Pipeable|\Closure|array<\Cortex\Contracts\Pipeable|\Closure> $stage Single stage or array of parallel stages
     */
    public function pipe(Pipeable|Closure|array $stage): self
    {
        $this->stages[] = is_array($stage)
            ? new ParallelGroup(...$stage)
            : $stage;

        return $this;
    }

    /**
     * Pipe multiple stages into the pipeline.
     *
     * @param array<\Cortex\Contracts\Pipeable|\Closure> $stages
     */
    public function pipeMany(Pipeable|Closure ...$stages): self
    {
        foreach ($stages as $stage) {
            $this->pipe($stage);
        }

        return $this;
    }

    /**
     * Prepend a stage to the pipeline.
     *
     * @param \Cortex\Contracts\Pipeable|\Closure|array<\Cortex\Contracts\Pipeable|\Closure> $stage Single stage or array of parallel stages
     */
    public function prepend(Pipeable|Closure|array $stage): self
    {
        array_unshift($this->stages, is_array($stage)
            ? new ParallelGroup(...$stage)
            : $stage);

        return $this;
    }

    /**
     * Process the payload through the pipeline.
     *
     * @param \Cortex\Pipeline\RuntimeConfig|null $config Optional runtime config. If not provided, a new one will be created.
     */
    public function invoke(mixed $payload = null, ?RuntimeConfig $config = null): mixed
    {
        $config ??= new RuntimeConfig();

        $config->setStreaming($this->streaming);

        $this->dispatchEvent(new PipelineStart($this, $payload, $config));

        try {
            $pipeline = $this->getInvokablePipeline(fn(mixed $payload, RuntimeConfig $config): mixed => $payload, $config);
            $result = $pipeline($payload, $config);
        } catch (Throwable $e) {
            $this->dispatchEvent(new PipelineError($this, $payload, $config, $e));

            foreach ($this->catchCallbacks as $callback) {
                $callback($e, $config->setException($e));
            }

            throw $e;
        } finally {
            if ($this->finally !== null) {
                ($this->finally)($config, $payload, $this);
            }
        }

        $this->dispatchEvent(new PipelineEnd($this, $payload, $config, $result ?? null));

        return $result;
    }

    /**
     * Ensures that all LLMs in the pipeline are streaming.
     */
    public function stream(mixed $payload = null, ?RuntimeConfig $config = null): mixed
    {
        return $this->enableStreaming()->invoke($payload, $config);
    }

    public function __invoke(mixed $payload = null, ?RuntimeConfig $config = null): mixed
    {
        return $this->invoke($payload, $config);
    }

    /**
     * Get the stages.
     *
     * @return array<\Cortex\Contracts\Pipeable|\Closure>
     */
    public function getStages(): array
    {
        return $this->stages;
    }

    /**
     * Pipeline's themselves are also pipeable.
     */
    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $pipeline = $this->getInvokablePipeline($next, $config);

        return $pipeline($payload, $config);
    }

    /**
     * Enable streaming for all LLMs in the pipeline.
     */
    public function enableStreaming(bool $streaming = true): self
    {
        foreach ($this->getStages() as $stage) {
            $this->setLLMStreaming($stage, $streaming);
        }

        return $this;
    }

    /**
     * Disable streaming for all LLMs in the pipeline.
     */
    public function disableStreaming(): self
    {
        return $this->enableStreaming(false);
    }

    /**
     * Convenience method to add an output parser to the pipeline.
     */
    public function output(OutputParser $parser): self
    {
        return $this->pipe($parser);
    }

    public function isStreaming(): bool
    {
        return $this->streaming;
    }

    /**
     * Register a listener for when this pipeline starts.
     */
    public function onStart(Closure $listener): self
    {
        return $this->on(PipelineStart::class, $listener);
    }

    /**
     * Register a listener for when this pipeline ends.
     */
    public function onEnd(Closure $listener): self
    {
        if ($this->streaming) {
            return $this->onLastLLMStreamEnd($listener);
        }

        return $this->on(PipelineEnd::class, $listener);
    }

    /**
     * Register a listener for when this pipeline errors.
     */
    public function onError(Closure $listener): self
    {
        return $this->on(PipelineError::class, $listener);
    }

    /**
     * Register a callback to catch exceptions during pipeline execution.
     * The callback receives the exception and RuntimeConfig instance.
     * Multiple callbacks can be registered and will all be called when an exception occurs.
     *
     * @param \Closure(\Throwable, \Cortex\Pipeline\RuntimeConfig): mixed $callback
     */
    public function catch(Closure $callback): self
    {
        $this->catchCallbacks[] = $callback;

        return $this;
    }

    /**
     * Register a callback to run when the pipeline finally completes.
     *
     * @param \Closure(\Cortex\Pipeline\RuntimeConfig, mixed, \Cortex\Pipeline): void $callback
     */
    public function finally(Closure $callback): self
    {
        $this->finally = $callback;

        return $this;
    }

    /**
     * Register a listener for when a stage starts in this pipeline.
     */
    public function onStageStart(Closure $listener): self
    {
        return $this->on(StageStart::class, $listener);
    }

    /**
     * Register a listener for when a stage ends in this pipeline.
     */
    public function onStageEnd(Closure $listener): self
    {
        return $this->on(StageEnd::class, $listener);
    }

    /**
     * Register a listener for when a stage errors in this pipeline.
     */
    public function onStageError(Closure $listener): self
    {
        return $this->on(StageError::class, $listener);
    }

    /**
     * Check if an event belongs to this pipeline instance.
     */
    protected function eventBelongsToThisInstance(object $event): bool
    {
        return match (true) {
            $event instanceof PipelineEvent, $event instanceof StageEvent => $event->pipeline === $this,
            default => false,
        };
    }

    /**
     * Create the callable for the current stage.
     */
    protected function carry(Closure $next, Pipeable|Closure $stage, RuntimeConfig $config): Closure
    {
        return function (mixed $payload) use ($next, $stage, $config): mixed {
            $this->dispatchEvent(new StageStart($this, $stage, $payload, $config));

            try {
                $result = match (true) {
                    $stage instanceof Pipeable => $stage->handlePipeable($payload, $config, $next),
                    default => $this->invokeCallable($stage, $payload, $config, $next),
                };

                $this->dispatchEvent(new StageEnd($this, $stage, $payload, $config, $result));

                return $result;
            } catch (Throwable $e) {
                $this->dispatchEvent(new StageError($this, $stage, $payload, $config, $e));

                foreach ($this->catchCallbacks as $callback) {
                    $callback($e, $config->setException($e));
                }

                throw $e;
            } finally {
                if ($this->finally !== null) {
                    ($this->finally)($config, $payload, $this);
                }
            }
        };
    }

    /**
     * Invoke a callable stage.
     */
    protected function invokeCallable(Closure $stage, mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $stage($payload, $config, $next);
    }

    /**
     * Get the invokable pipeline.
     */
    protected function getInvokablePipeline(Closure $next, RuntimeConfig $config): Closure
    {
        return array_reduce(
            array_reverse($this->stages),
            fn(Closure $carry, Pipeable|Closure $stage): Closure => $this->carry($carry, $stage, $config),
            $next,
        );
    }

    /**
     * Recursively traverse stages to enable/disable streaming on LLM instances.
     */
    protected function setLLMStreaming(mixed $stage, bool $streaming = true): void
    {
        if ($stage instanceof LLM) {
            $stage->withStreaming($streaming);
        } elseif ($stage instanceof self || $stage instanceof ParallelGroup) {
            foreach ($stage->getStages() as $subStage) {
                $this->setLLMStreaming($subStage, $streaming);
            }
        }

        $this->streaming = $streaming;
    }

    /**
     * Register a listener for when the last LLM's stream ends in this pipeline.
     * This tracks LLM stages as they execute and registers the listener on the last one.
     * This is useful for knowing when a streaming pipeline has fully completed,
     * especially when there are multiple steps that create multiple LLM calls.
     */
    public function onLastLLMStreamEnd(Closure $listener): self
    {
        $streamEndDispatched = false;
        $lastLLM = null;

        // Track LLM stages as they execute by listening to StageEnd events
        $this->onStageEnd(function (StageEnd $event) use (&$lastLLM, $listener, &$streamEndDispatched): void {
            if ($event->stage instanceof LLM && $event->stage->isStreaming()) {
                // Register listener on this LLM for when its stream ends
                // Each time a new LLM stage ends, it becomes the "last" one
                // So we register the listener on each one, but only the last one's will fire
                $currentLLM = $event->stage;
                $lastLLM = $currentLLM;

                // Register listener on the LLM instance for ChatModelStreamEnd events
                // AbstractLLM implements onStreamEnd, so we can call it via method_exists check
                $currentLLM->onStreamEnd(function (ChatModelStreamEnd $streamEndEvent) use ($listener, &$streamEndDispatched, &$lastLLM, $currentLLM, $event): void {
                    // Only dispatch if this is the last LLM we tracked and it hasn't been dispatched yet
                    if (! $streamEndDispatched && $streamEndEvent->llm === $lastLLM && $streamEndEvent->llm === $currentLLM) {
                        $streamEndDispatched = true;
                        $listener(new PipelineEnd($this, $event->payload, $event->config, $event->result));
                    }
                });
            }
        });

        return $this;
    }
}
