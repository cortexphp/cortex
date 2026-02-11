<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers;

use Psr\Log\LogLevel;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Cortex\Events\Contracts\CortexEvent;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\InternalEventSubscriber;

final readonly class LoggingSubscriber implements InternalEventSubscriber
{
    public function __construct(
        private LoggerInterface $logger,
        private string $level = LogLevel::INFO,
    ) {}

    public function subscribe(InternalEventDispatcher $dispatcher): void
    {
        $dispatcher->listenToAll(function (CortexEvent $event): void {
            $eventsToIgnore = [
                'pipeline.*',
                'stage.*',
                'agent.stream_chunk',
                'runtime_config.*',
                'chat_model.stream',
                'output_parser.*',
            ];

            if (Str::is($eventsToIgnore, $event->eventId())) {
                return;
            }

            $context = [
                // 'run_id' => $event->config?->runId,
                ...$event->toArray(),
            ];

            $this->logger->log($this->level, $event->eventId(), $context);
        });
    }
}
