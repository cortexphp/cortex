<?php

declare(strict_types=1);

namespace Cortex;

use Closure;
use Throwable;
use Cortex\LLM\Contracts\LLM;
use Cortex\Contracts\Pipeable;
use Cortex\Events\PipelineEnd;
use Cortex\Events\PipelineError;
use Cortex\Events\PipelineStart;
use Cortex\Contracts\OutputParser;
use Cortex\Pipeline\RuntimeContext;
use Illuminate\Support\Traits\Dumpable;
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
     * @var array<callable|Pipeable>
     */
    protected array $stages = [];

    /**
     * The runtime context for this pipeline execution.
     */
    protected ?RuntimeContext $context = null;

    public function __construct(callable|Pipeable ...$stages)
    {
        $this->stages = $stages;
    }

    /**
     * Add a stage or parallel group to the pipeline.
     *
     * When an array of stages is provided, they will be executed in parallel using amphp.
     * The results of parallel stages will be merged into a single payload.
     *
     * @param callable|Pipeable|array<callable|Pipeable> $stage Single stage or array of parallel stages
     */
    public function pipe(callable|Pipeable|array $stage): self
    {
        $this->stages[] = is_array($stage)
            ? new ParallelGroup(...$stage)
            : $stage;

        return $this;
    }

    /**
     * Process the payload through the pipeline.
     *
     * @param \Cortex\Pipeline\RuntimeContext|null $context Optional runtime context. If not provided, a new one will be created.
     */
    public function invoke(mixed $payload = null, ?RuntimeContext $context = null): mixed
    {
        $context ??= new RuntimeContext();

        $this->dispatchEvent(new PipelineStart($this, $payload, $context));

        try {
            $pipeline = $this->getInvokablePipeline(fn(mixed $payload, RuntimeContext $context): mixed => $payload, $context);
            $result = $pipeline($payload, $context);
        } catch (Throwable $e) {
            $this->dispatchEvent(new PipelineError($this, $payload, $context, $e));

            throw $e;
        }

        $this->dispatchEvent(new PipelineEnd($this, $payload, $context, $result));

        return $result;
    }

    /**
     * Ensures that all LLMs in the pipeline are streaming.
     */
    public function stream(mixed $payload = null): mixed
    {
        return $this->enableStreaming()->invoke($payload);
    }

    public function __invoke(mixed $payload = null): mixed
    {
        return $this->invoke($payload);
    }

    /**
     * Get the stages.
     *
     * @return array<callable|Pipeable>
     */
    public function getStages(): array
    {
        return $this->stages;
    }

    /**
     * Pipeline's themselves are also pipeable.
     */
    public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
    {
        $pipeline = $this->getInvokablePipeline($next, $context);

        return $pipeline($payload, $context);
    }

    /**
     * Enable streaming for all LLMs in the pipeline.
     */
    public function enableStreaming(): self
    {
        foreach ($this->getStages() as $stage) {
            $this->setLLMStreaming($stage, true);
        }

        return $this;
    }

    /**
     * Disable streaming for all LLMs in the pipeline.
     */
    public function disableStreaming(): self
    {
        foreach ($this->getStages() as $stage) {
            $this->setLLMStreaming($stage, false);
        }

        return $this;
    }

    /**
     * Convenience method to add an output parser to the pipeline.
     */
    public function output(OutputParser $parser): self
    {
        return $this->pipe($parser);
    }

    /**
     * Create the callable for the current stage.
     */
    protected function carry(callable $next, callable|Pipeable $stage, RuntimeContext $context): Closure
    {
        return fn(mixed $payload): mixed => match (true) {
            $stage instanceof Pipeable => $stage->handlePipeable($payload, $context, $next),
            default => $this->invokeCallable($stage, $payload, $context, $next),
        };
    }

    /**
     * Invoke a callable stage.
     */
    protected function invokeCallable(callable $stage, mixed $payload, RuntimeContext $context, Closure $next): mixed
    {
        return $stage($payload, $context, $next);
    }

    /**
     * Get the invokable pipeline.
     */
    protected function getInvokablePipeline(Closure $next, RuntimeContext $context): Closure
    {
        return array_reduce(
            array_reverse($this->stages),
            fn(Closure $carry, callable|Pipeable $stage): Closure => $this->carry($carry, $stage, $context),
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
    }
}
