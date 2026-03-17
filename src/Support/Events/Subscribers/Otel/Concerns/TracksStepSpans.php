<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel\Concerns;

use Cortex\Events\AgentStepEnd;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\Subscribers\Otel\GenAiAttributes;

trait TracksStepSpans
{
    /**
     * @var array<string, array{span: SpanInterface, scope: ScopeInterface}>
     */
    private array $stepSpans = [];

    private function registerStepListeners(InternalEventDispatcher $dispatcher, TracerInterface $tracer): void
    {
        $dispatcher->listen(AgentStepStart::class, function (AgentStepStart $event) use ($tracer): void {
            $runId = $event->config?->runId ?? 'default';

            $span = $tracer->spanBuilder('agent.step')
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute(GenAiAttributes::AGENT_ID, $event->agent->getId());

            if ($event->config?->runId !== null) {
                $span->setAttribute('cortex.run_id', $event->config->runId);
            }

            $this->stepSpans[$runId] = [
                'span' => $span,
                'scope' => $span->activate(),
            ];
        });

        $dispatcher->listen(AgentStepEnd::class, function (AgentStepEnd $event): void {
            $runId = $event->config?->runId ?? 'default';

            if (! isset($this->stepSpans[$runId])) {
                return;
            }

            ['span' => $span, 'scope' => $scope] = $this->stepSpans[$runId];

            $scope->detach();
            $span->end();

            unset($this->stepSpans[$runId]);
        });

        $dispatcher->listen(AgentStepError::class, function (AgentStepError $event): void {
            $runId = $event->config?->runId ?? 'default';

            if (! isset($this->stepSpans[$runId])) {
                return;
            }

            ['span' => $span, 'scope' => $scope] = $this->stepSpans[$runId];

            $span->setStatus(StatusCode::STATUS_ERROR, $event->exception->getMessage());
            $span->recordException($event->exception);

            $scope->detach();
            $span->end();

            unset($this->stepSpans[$runId]);
        });
    }
}
