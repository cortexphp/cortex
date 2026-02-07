<?php

declare(strict_types=1);

namespace Cortex\Support\Events;

interface InternalEventSubscriber
{
    public function subscribe(InternalEventDispatcher $dispatcher): void;
}
