<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Agents\Contracts\Middleware;
use Cortex\Events\Contracts\MiddlewareEvent;

readonly class MiddlewareError implements MiddlewareEvent
{
    public function __construct(
        public Middleware $middleware,
        public RuntimeConfig $config,
        public string $hook,
        public Throwable $exception,
    ) {}

    public function eventId(): string
    {
        return 'middleware.error';
    }

    public function toArray(): array
    {
        return [
            'run_id' => $this->config->runId,
            'middleware' => $this->middleware::class,
            'hook' => $this->hook,
            'exception' => $this->exception->getMessage(),
        ];
    }
}
