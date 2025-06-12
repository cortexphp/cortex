<?php

declare(strict_types=1);

namespace Cortex\Support;

use Illuminate\Contracts\Events\Dispatcher;
use Psr\EventDispatcher\EventDispatcherInterface;

class IlluminateEventDispatcherBridge implements EventDispatcherInterface
{
    public function __construct(
        protected Dispatcher $dispatcher,
    ) {}

    public function dispatch(object $event): object
    {
        $this->dispatcher->dispatch($event);

        return $event;
    }
}
