<?php

declare(strict_types=1);

namespace Cortex\Support\Traits;

use Psr\EventDispatcher\EventDispatcherInterface;

trait DispatchesEvents
{
    use DiscoversPsrImplementations;

    protected ?EventDispatcherInterface $eventDispatcher = null;

    /**
     * Get the event dispatcher.
     */
    public function getEventDispatcher(): ?EventDispatcherInterface
    {
        return $this->eventDispatcher ?? $this->discoverEventDispatcher();
    }

    /**
     * Set a specific event dispatcher.
     */
    public function setEventDispatcher(EventDispatcherInterface $eventDispatcher): void
    {
        $this->eventDispatcher = $eventDispatcher;
    }

    /**
     * Dispatch an event.
     */
    public function dispatchEvent(object $event): void
    {
        $this->getEventDispatcher()?->dispatch($event);
    }
}
