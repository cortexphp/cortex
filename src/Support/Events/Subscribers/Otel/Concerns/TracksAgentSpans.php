<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel\Concerns;

use Cortex\Events\AgentEnd;
use Cortex\Events\AgentStart;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\Subscribers\Otel\GenAiAttributes;

trait TracksAgentSpans
{
    /**
     * @var array<string, array{span: SpanInterface, scope: ScopeInterface}>
     */
    private array $agentSpans = [];

    private function registerAgentListeners(InternalEventDispatcher $dispatcher, TracerInterface $tracer): void
    {
        $dispatcher->listen(AgentStart::class, function (AgentStart $event) use ($tracer): void {
            $runId = $event->config?->runId ?? 'default';
            $agentName = $event->agent->getName();

            $spanName = $agentName !== null ? 'invoke_agent ' . $agentName : 'invoke_agent';

            $span = $tracer->spanBuilder($spanName)
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute(GenAiAttributes::OPERATION_NAME, 'invoke_agent');
            $span->setAttribute(GenAiAttributes::AGENT_ID, $event->agent->getId());

            if ($agentName !== null) {
                $span->setAttribute(GenAiAttributes::AGENT_NAME, $agentName);
            }

            $agentDescription = $event->agent->getDescription();

            if ($agentDescription !== null) {
                $span->setAttribute(GenAiAttributes::AGENT_DESCRIPTION, $agentDescription);
            }

            if ($event->config?->runId !== null) {
                $span->setAttribute('cortex.run_id', $event->config->runId);
            }

            if ($event->config?->threadId !== null) {
                $span->setAttribute(GenAiAttributes::CONVERSATION_ID, $event->config->threadId);
            }

            $this->agentSpans[$runId] = [
                'span' => $span,
                'scope' => $span->activate(),
            ];
        });

        $dispatcher->listen(AgentEnd::class, function (AgentEnd $event): void {
            $runId = $event->config?->runId ?? 'default';

            if (! isset($this->agentSpans[$runId])) {
                return;
            }

            ['span' => $span, 'scope' => $scope] = $this->agentSpans[$runId];

            $scope->detach();
            $span->end();

            unset($this->agentSpans[$runId]);
        });
    }
}
