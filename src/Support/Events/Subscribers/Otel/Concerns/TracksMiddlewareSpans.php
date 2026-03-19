<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel\Concerns;

use Cortex\Events\MiddlewareEnd;
use Cortex\Events\MiddlewareError;
use Cortex\Events\MiddlewareStart;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use Cortex\Support\Events\InternalEventDispatcher;

trait TracksMiddlewareSpans
{
    /**
     * Active middleware spans keyed by "{runId}:{middlewareClass}:{hook}".
     * Not activated (no scope) — middleware may be nested within streaming contexts.
     *
     * @var array<string, SpanInterface>
     */
    private array $middlewareSpans = [];

    private function registerMiddlewareListeners(InternalEventDispatcher $dispatcher, TracerInterface $tracer): void
    {
        $dispatcher->listen(MiddlewareStart::class, function (MiddlewareStart $event) use ($tracer): void {
            $middlewareClass = $event->middleware::class;
            $shortName = class_basename($middlewareClass);

            $span = $tracer->spanBuilder($event->hook . ' ' . $shortName)
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute('cortex.middleware.class', $middlewareClass);
            $span->setAttribute('cortex.middleware.hook', $event->hook);

            $span->setAttribute('cortex.run_id', $event->config->runId);

            $this->middlewareSpans[$this->middlewareKey($event->middleware::class, $event->hook, $event->config->runId)] = $span;
        });

        $dispatcher->listen(MiddlewareEnd::class, function (MiddlewareEnd $event): void {
            $key = $this->middlewareKey($event->middleware::class, $event->hook, $event->config->runId);

            if (! isset($this->middlewareSpans[$key])) {
                return;
            }

            $this->middlewareSpans[$key]->end();

            unset($this->middlewareSpans[$key]);
        });

        $dispatcher->listen(MiddlewareError::class, function (MiddlewareError $event): void {
            $key = $this->middlewareKey($event->middleware::class, $event->hook, $event->config->runId);

            if (! isset($this->middlewareSpans[$key])) {
                return;
            }

            $span = $this->middlewareSpans[$key];
            $span->setStatus(StatusCode::STATUS_ERROR, $event->exception->getMessage());
            $span->recordException($event->exception);
            $span->end();

            unset($this->middlewareSpans[$key]);
        });
    }

    private function middlewareKey(string $class, string $hook, ?string $runId): string
    {
        return ($runId ?? 'default') . ':' . $class . ':' . $hook;
    }
}
