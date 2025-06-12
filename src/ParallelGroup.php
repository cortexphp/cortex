<?php

declare(strict_types=1);

namespace Cortex;

use Closure;
use Cortex\Contracts\Pipeable;
use Cortex\Support\Traits\CanPipe;

use function React\Async\async;
use function React\Async\await;
use function React\Async\parallel;

/**
 * Groups multiple stages to be executed in parallel.
 */
class ParallelGroup implements Pipeable
{
    use CanPipe;

    /**
     * The array of stages.
     *
     * @var array<callable|Pipeable>
     */
    protected array $stages = [];

    public function __construct(callable|Pipeable ...$stages)
    {
        $this->stages = $stages;
    }

    /**
     * Execute grouped stages in parallel and pass collected results to next stage.
     */
    public function handlePipeable(mixed $payload, Closure $next): mixed
    {
        $promises = [];

        foreach ($this->stages as $stage) {
            $promises[] = async(fn(): mixed => $this->processStage($stage, $payload));
        }

        $results = await(parallel($promises));

        return $next(array_values($results));
    }

    /**
     * @return array<callable|Pipeable>
     */
    public function getStages(): array
    {
        return $this->stages;
    }

    /**
     * Process individual stage with error handling.
     */
    protected function processStage(callable|Pipeable $stage, mixed $payload): mixed
    {
        return match (true) {
            $stage instanceof Pipeable => $stage->handlePipeable($payload, fn(mixed $p): mixed => $p),
            default => $stage($payload, fn(mixed $p): mixed => $p)
        };
    }
}
