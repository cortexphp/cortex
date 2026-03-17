<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel\Concerns;

use Cortex\Events\ToolCallEnd;
use Cortex\Events\ToolCallStart;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\Subscribers\Otel\GenAiAttributes;

trait TracksToolSpans
{
    /**
     * Active tool call spans keyed by tool call id.
     * Not activated (no scope) since tool calls may run concurrently.
     *
     * @var array<string, SpanInterface>
     */
    private array $toolSpans = [];

    private function registerToolListeners(InternalEventDispatcher $dispatcher, TracerInterface $tracer): void
    {
        $dispatcher->listen(ToolCallStart::class, function (ToolCallStart $event) use ($tracer): void {
            $toolCallId = $event->toolCall->id;
            $toolName = $event->toolCall->function->name;

            $span = $tracer->spanBuilder('execute_tool ' . $toolName)
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute(GenAiAttributes::OPERATION_NAME, 'execute_tool');
            $span->setAttribute(GenAiAttributes::TOOL_NAME, $toolName);
            $span->setAttribute(GenAiAttributes::TOOL_CALL_ID, $toolCallId);
            $span->setAttribute(GenAiAttributes::TOOL_CALL_ARGUMENTS, $event->toolCall->function->arguments);

            if ($event->config?->runId !== null) {
                $span->setAttribute('cortex.run_id', $event->config->runId);
            }

            $this->toolSpans[$toolCallId] = $span;
        });

        $dispatcher->listen(ToolCallEnd::class, function (ToolCallEnd $event): void {
            $toolCallId = $event->toolMessage->id;

            if (! isset($this->toolSpans[$toolCallId])) {
                return;
            }

            $span = $this->toolSpans[$toolCallId];

            $span->setAttribute(GenAiAttributes::TOOL_CALL_RESULT, $event->toolMessage->content);
            $span->end();

            unset($this->toolSpans[$toolCallId]);
        });
    }
}
