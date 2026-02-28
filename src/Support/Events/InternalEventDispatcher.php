<?php

declare(strict_types=1);

namespace Cortex\Support\Events;

final class InternalEventDispatcher
{
    /**
     * @var array<class-string, array<int, callable>>
     */
    private array $listeners = [];

    /**
     * @var array<int, callable>
     */
    private array $anyListeners = [];

    /**
     * @var array<int, InternalEventSubscriber>
     */
    private array $subscribers = [];

    private static ?self $instance = null;

    private function __construct() {}

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function dispatch(object $event): void
    {
        foreach ($this->anyListeners as $listener) {
            $listener($event);
        }

        foreach ($this->listeners as $eventClass => $listeners) {
            if ($event instanceof $eventClass) {
                foreach ($listeners as $listener) {
                    $listener($event);
                }
            }
        }
    }

    public function hasListeners(): bool
    {
        return $this->anyListeners !== [] || $this->listeners !== [];
    }

    public function listen(string $eventClass, callable $listener): void
    {
        $this->listeners[$eventClass][] = $listener;
    }

    public function listenToAll(callable $listener): void
    {
        $this->anyListeners[] = $listener;
    }

    public function subscribe(InternalEventSubscriber $subscriber): void
    {
        $id = spl_object_id($subscriber);

        if (isset($this->subscribers[$id])) {
            return;
        }

        $this->subscribers[$id] = $subscriber;
        $subscriber->subscribe($this);
    }
}
