<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline\RuntimeConfig;
use Cortex\Agents\Contracts\Middleware;
use Cortex\Events\Contracts\MiddlewareEvent;

readonly class MiddlewareEnd implements MiddlewareEvent
{
    public function __construct(
        public Middleware $middleware,
        public RuntimeConfig $config,
        public string $hook,
    ) {}

    public function eventId(): string
    {
        return 'middleware.end';
    }

    public function toArray(): array
    {
        return [
            'run_id' => $this->config->runId,
            'middleware' => $this->middleware::class,
            'hook' => $this->hook,
        ];
    }
}
