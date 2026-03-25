<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel;

use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\InternalEventSubscriber;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use Cortex\Support\Events\Subscribers\Otel\Concerns\TracksLlmSpans;
use Cortex\Support\Events\Subscribers\Otel\Concerns\TracksStepSpans;
use Cortex\Support\Events\Subscribers\Otel\Concerns\TracksToolSpans;
use Cortex\Support\Events\Subscribers\Otel\Concerns\TracksAgentSpans;
use Cortex\Support\Events\Subscribers\Otel\Concerns\SerializesMessages;
use Cortex\Support\Events\Subscribers\Otel\Concerns\TracksMiddlewareSpans;

final class OpenTelemetrySubscriber implements InternalEventSubscriber
{
    use TracksAgentSpans;
    use TracksStepSpans;
    use TracksMiddlewareSpans;
    use TracksLlmSpans;
    use TracksToolSpans;
    use SerializesMessages;

    private const string TRACER_NAME = 'cortex';

    public function __construct(
        private readonly TracerProviderInterface $tracerProvider,
    ) {}

    public function subscribe(InternalEventDispatcher $dispatcher): void
    {
        $tracer = $this->tracerProvider->getTracer(self::TRACER_NAME);

        $this->registerAgentListeners($dispatcher, $tracer);
        $this->registerStepListeners($dispatcher, $tracer);
        $this->registerMiddlewareListeners($dispatcher, $tracer);
        $this->registerLlmListeners($dispatcher, $tracer);
        $this->registerToolListeners($dispatcher, $tracer);
    }
}
