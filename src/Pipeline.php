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
use Cortex\Pipeline\RuntimeConfig;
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
    protected ?RuntimeConfig $config = null;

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
     * @param \Cortex\Pipeline\RuntimeConfig|null $config Optional runtime config. If not provided, a new one will be created.
     */
    public function invoke(mixed $payload = null, ?RuntimeConfig $config = null): mixed
    {
        $config ??= new RuntimeConfig();

        $this->dispatchEvent(new PipelineStart($this, $payload, $config));

        try {
            $pipeline = $this->getInvokablePipeline(fn(mixed $payload, RuntimeConfig $config): mixed => $payload, $config);
            $result = $pipeline($payload, $config);
        } catch (Throwable $e) {
            $this->dispatchEvent(new PipelineError($this, $payload, $config, $e));

            throw $e;
        }

        $this->dispatchEvent(new PipelineEnd($this, $payload, $config, $result));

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
    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $pipeline = $this->getInvokablePipeline($next, $config);

        return $pipeline($payload, $config);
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
    protected function carry(callable $next, callable|Pipeable $stage, RuntimeConfig $config): Closure
    {
        return fn(mixed $payload): mixed => match (true) {
            $stage instanceof Pipeable => $stage->handlePipeable($payload, $config, $next),
            default => $this->invokeCallable($stage, $payload, $config, $next),
        };
    }

    /**
     * Invoke a callable stage.
     */
    protected function invokeCallable(callable $stage, mixed $payload, RuntimeConfig $config, Closure $next): mixed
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
            function (Closure $carry, callable|Pipeable $stage) use ($config): Closure {
                // TODO: dispatch before event
                $result = $this->carry($carry, $stage, $config);
                // TODO: dispatch after event
                return $result;
            },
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
