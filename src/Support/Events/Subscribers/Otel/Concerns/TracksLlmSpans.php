<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel\Concerns;

use Cortex\LLM\Contracts\Tool;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\Events\ChatModelStreamEnd;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\Subscribers\Otel\GenAiAttributes;

trait TracksLlmSpans
{
    /**
     * Active LLM call spans keyed by a fixed context key.
     * Not activated (no scope) since in streaming mode the closing event fires inside a lazy
     * generator that may be consumed after the current scope has already been cleaned up.
     * The span still inherits the correct parent (step span) via context at creation time.
     *
     * @var array<string, SpanInterface>
     */
    private array $llmSpans = [];

    private function registerLlmListeners(InternalEventDispatcher $dispatcher, TracerInterface $tracer): void
    {
        $dispatcher->listen(ChatModelStart::class, function (ChatModelStart $event) use ($tracer): void {
            $model = $event->llm->getModel();
            $provider = $event->llm->getModelProvider()->value;
            $toolDefinitions = $event->llm->getToolConfig()?->tools;

            $span = $tracer->spanBuilder('chat ' . $model)
                ->setSpanKind(SpanKind::KIND_CLIENT)
                ->startSpan();

            $span->setAttribute(GenAiAttributes::OPERATION_NAME, 'chat');
            $span->setAttribute(GenAiAttributes::SYSTEM, $provider);
            $span->setAttribute(GenAiAttributes::PROVIDER_NAME, $provider);
            $span->setAttribute(GenAiAttributes::REQUEST_MODEL, $model);
            $span->setAttribute(GenAiAttributes::INPUT_MESSAGES, $this->serializeMessages($event->messages));

            if ($toolDefinitions !== null) {
                $span->setAttribute(
                    GenAiAttributes::TOOL_DEFINITIONS,
                    (string) json_encode(array_map(fn(Tool $tool): array => $tool->format(), $toolDefinitions)),
                );
            }

            if ($event->llm->getMaxTokens() !== null) {
                $span->setAttribute(GenAiAttributes::REQUEST_MAX_TOKENS, $event->llm->getMaxTokens());
            }

            if ($event->llm->getTemperature() !== null) {
                $span->setAttribute(GenAiAttributes::REQUEST_TEMPERATURE, $event->llm->getTemperature());
            }

            $this->llmSpans[$this->llmContextKey()] = $span;
        });

        $dispatcher->listen(ChatModelEnd::class, function (ChatModelEnd $event): void {
            $key = $this->llmContextKey();

            if (! isset($this->llmSpans[$key])) {
                return;
            }

            $span = $this->llmSpans[$key];

            if ($event->result instanceof ChatResult) {
                $usage = $event->result->usage;

                $span->setAttribute(GenAiAttributes::USAGE_INPUT_TOKENS, $usage->promptTokens);

                if ($usage->completionTokens !== null) {
                    $span->setAttribute(GenAiAttributes::USAGE_OUTPUT_TOKENS, $usage->completionTokens);
                }

                $responseModel = $event->result->generation->message->metadata?->model;

                if ($responseModel !== null) {
                    $span->setAttribute(GenAiAttributes::RESPONSE_MODEL, $responseModel);
                }

                $span->setAttribute(
                    GenAiAttributes::OUTPUT_MESSAGES,
                    $this->serializeMessages(new MessageCollection([$event->result->generation->message])),
                );
            }

            $span->end();

            unset($this->llmSpans[$key]);
        });

        $dispatcher->listen(ChatModelError::class, function (ChatModelError $event): void {
            $key = $this->llmContextKey();

            if (! isset($this->llmSpans[$key])) {
                return;
            }

            $span = $this->llmSpans[$key];

            $span->setStatus(StatusCode::STATUS_ERROR, $event->exception->getMessage());
            $span->recordException($event->exception);
            $span->end();

            unset($this->llmSpans[$key]);
        });

        $dispatcher->listen(ChatModelStreamEnd::class, function (ChatModelStreamEnd $event): void {
            $key = $this->llmContextKey();

            if (! isset($this->llmSpans[$key])) {
                return;
            }

            $span = $this->llmSpans[$key];
            $usage = $event->chunk->usage;

            if ($usage !== null) {
                $span->setAttribute(GenAiAttributes::USAGE_INPUT_TOKENS, $usage->promptTokens);

                if ($usage->completionTokens !== null) {
                    $span->setAttribute(GenAiAttributes::USAGE_OUTPUT_TOKENS, $usage->completionTokens);
                }
            }

            $span->end();

            unset($this->llmSpans[$key]);
        });
    }

    /**
     * LLM events don't carry a run_id, so we use a fixed key per concurrent LLM call.
     * Since LLM calls are synchronous within a step, a single key per subscriber is sufficient.
     * For concurrent calls, users should provide their own TracerProvider with context propagation.
     */
    private function llmContextKey(): string
    {
        return 'llm_current';
    }
}
