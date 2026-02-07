<?php

declare(strict_types=1);

namespace Cortex\Support\Traits;

use Closure;
use Psr\EventDispatcher\EventDispatcherInterface;
use Cortex\Support\Events\InternalEventDispatcher;

trait DispatchesEvents
{
    use DiscoversPsrImplementations;

    protected ?EventDispatcherInterface $eventDispatcher = null;

    /**
     * Instance-specific event listeners.
     *
     * @var array<string, array<\Closure>>
     */
    protected array $instanceListeners = [];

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
    public function dispatchEvent(object $event, bool $dispatchToGlobalDispatcher = true): void
    {
        // Check instance-specific listeners first
        $eventClass = $event::class;

        if (isset($this->instanceListeners[$eventClass])) {
            foreach ($this->instanceListeners[$eventClass] as $listener) {
                if ($this->eventBelongsToThisInstance($event)) {
                    $listener($event);
                }
            }
        }

        // Dispatch to internal subscribers
        InternalEventDispatcher::instance()->dispatch($event);

        // Then dispatch to global dispatcher
        if ($dispatchToGlobalDispatcher) {
            $this->getEventDispatcher()?->dispatch($event);
        }
    }

    /**
     * Register an instance-specific listener.
     */
    public function on(string $eventClass, Closure $listener, bool $once = false): static
    {
        if ($once && $this->hasListener($eventClass)) {
            return $this;
        }

        if (! isset($this->instanceListeners[$eventClass])) {
            $this->instanceListeners[$eventClass] = [];
        }

        $this->instanceListeners[$eventClass][] = $listener;

        return $this;
    }

    public function hasListener(string $eventClass): bool
    {
        return isset($this->instanceListeners[$eventClass])
            && count($this->instanceListeners[$eventClass]) > 0;
    }

    /**
     * Register an instance-specific listener only if it hasn't been registered yet.
     */
    public function once(string $eventClass, Closure $listener): static
    {
        return $this->on($eventClass, $listener, once: true);
    }

    /**
     * Check if an event belongs to this instance.
     *
     * Each class using this trait MUST implement this method to define
     * how to identify events that belong to this specific instance.
     */
    abstract protected function eventBelongsToThisInstance(object $event): bool;
}
