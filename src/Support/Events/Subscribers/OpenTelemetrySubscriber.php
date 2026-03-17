<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers;

use Cortex\Events\AgentEnd;
use Cortex\Events\AgentStart;
use Cortex\Events\AgentStepEnd;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Cortex\Events\ChatModelEnd;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\Events\ToolCallEnd;
use Cortex\Events\ToolCallStart;
use Cortex\LLM\Contracts\Tool;
use Cortex\LLM\Data\ChatResult;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Support\Events\InternalEventSubscriber;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\API\Trace\TracerProviderInterface;

final class OpenTelemetrySubscriber implements InternalEventSubscriber
{
    private const string TRACER_NAME = 'cortex';

    private const string GEN_AI_SYSTEM = 'gen_ai.system';

    private const string GEN_AI_PROVIDER_NAME = 'gen_ai.provider.name';

    private const string GEN_AI_REQUEST_MODEL = 'gen_ai.request.model';

    private const string GEN_AI_RESPONSE_MODEL = 'gen_ai.response.model';

    private const string GEN_AI_OPERATION_NAME = 'gen_ai.operation.name';

    private const string GEN_AI_AGENT_ID = 'gen_ai.agent.id';

    private const string GEN_AI_AGENT_NAME = 'gen_ai.agent.name';

    private const string GEN_AI_AGENT_DESCRIPTION = 'gen_ai.agent.description';

    private const string GEN_AI_CONVERSATION_ID = 'gen_ai.conversation.id';

    private const string GEN_AI_TOOL_CALL_ID = 'gen_ai.tool.call.id';

    private const string GEN_AI_TOOL_NAME = 'gen_ai.tool.name';

    private const string GEN_AI_TOOL_DESCRIPTION = 'gen_ai.tool.description';

    private const string GEN_AI_TOOL_CALL_RESULT = 'gen_ai.tool.call.result';

    private const string GEN_AI_TOOL_DEFINITIONS = 'gen_ai.tool.definitions';

    private const string GEN_AI_USAGE_INPUT_TOKENS = 'gen_ai.usage.input_tokens';

    private const string GEN_AI_USAGE_OUTPUT_TOKENS = 'gen_ai.usage.output_tokens';

    private const string GEN_AI_TOOL_CALL_ARGUMENTS = 'gen_ai.tool.call.arguments';

    private const string GEN_AI_INPUT_MESSAGES = 'gen_ai.input.messages';

    private const string GEN_AI_OUTPUT_MESSAGES = 'gen_ai.output.messages';

    private const string GEN_AI_REQUEST_MAX_TOKENS = 'gen_ai.request.max_tokens';

    private const string GEN_AI_REQUEST_TEMPERATURE = 'gen_ai.request.temperature';

    /**
     * Active spans keyed by run_id.
     *
     * @var array<string, array{span: SpanInterface, scope: ScopeInterface}>
     */
    private array $agentSpans = [];

    /**
     * Active step spans keyed by run_id.
     *
     * @var array<string, array{span: SpanInterface, scope: ScopeInterface}>
     */
    private array $stepSpans = [];

    /**
     * Active LLM call spans keyed by run_id.
     * Not activated (no scope) since in streaming mode the closing event fires inside a lazy
     * generator that may be consumed after the current scope has already been cleaned up.
     * The span still inherits the correct parent (step span) via context at creation time.
     *
     * @var array<string, SpanInterface>
     */
    private array $llmSpans = [];

    /**
     * Active tool call spans keyed by tool call id.
     * Tool calls are not activated (no scope) since they may run concurrently.
     *
     * @var array<string, SpanInterface>
     */
    private array $toolSpans = [];

    public function __construct(
        private readonly TracerProviderInterface $tracerProvider,
    ) {}

    public function subscribe(InternalEventDispatcher $dispatcher): void
    {
        $tracer = $this->tracerProvider->getTracer(self::TRACER_NAME);

        $dispatcher->listen(AgentStart::class, function (AgentStart $event) use ($tracer): void {
            $runId = $event->config?->runId ?? 'default';
            $agentName = $event->agent->getName();

            $spanName = $agentName !== null ? 'invoke_agent '.$agentName : 'invoke_agent';

            $span = $tracer->spanBuilder($spanName)
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute(self::GEN_AI_OPERATION_NAME, 'invoke_agent');
            $span->setAttribute(self::GEN_AI_AGENT_ID, $event->agent->getId());

            if ($agentName !== null) {
                $span->setAttribute(self::GEN_AI_AGENT_NAME, $agentName);
            }

            $agentDescription = $event->agent->getDescription();

            if ($agentDescription !== null) {
                $span->setAttribute(self::GEN_AI_AGENT_DESCRIPTION, $agentDescription);
            }

            if ($event->config?->runId !== null) {
                $span->setAttribute('cortex.run_id', $event->config->runId);
            }

            if ($event->config?->threadId !== null) {
                $span->setAttribute(self::GEN_AI_CONVERSATION_ID, $event->config->threadId);
            }

            $scope = $span->activate();

            $this->agentSpans[$runId] = [
                'span' => $span,
                'scope' => $scope,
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

        $dispatcher->listen(AgentStepStart::class, function (AgentStepStart $event) use ($tracer): void {
            $runId = $event->config?->runId ?? 'default';

            $span = $tracer->spanBuilder('agent.step')
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute(self::GEN_AI_AGENT_ID, $event->agent->getId());

            if ($event->config?->runId !== null) {
                $span->setAttribute('cortex.run_id', $event->config->runId);
            }

            $scope = $span->activate();

            $this->stepSpans[$runId] = [
                'span' => $span,
                'scope' => $scope,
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

        $dispatcher->listen(ChatModelStart::class, function (ChatModelStart $event) use ($tracer): void {
            $runId = $this->resolveRunIdFromLlmContext();
            $model = $event->llm->getModel();
            $provider = $event->llm->getModelProvider()->value;
            $toolDefinitions = $event->llm->getToolConfig()?->tools;

            $span = $tracer->spanBuilder('chat '.$model)
                ->setSpanKind(SpanKind::KIND_CLIENT)
                ->startSpan();

            $span->setAttribute(self::GEN_AI_OPERATION_NAME, 'chat');
            $span->setAttribute(self::GEN_AI_SYSTEM, $provider);
            $span->setAttribute(self::GEN_AI_PROVIDER_NAME, $provider);
            $span->setAttribute(self::GEN_AI_REQUEST_MODEL, $model);
            $span->setAttribute(self::GEN_AI_INPUT_MESSAGES, $event->messages->toJson());

            if ($toolDefinitions !== null) {
                $span->setAttribute(
                    self::GEN_AI_TOOL_DEFINITIONS,
                    json_encode(array_map(fn(Tool $tool): array => $tool->format(), $toolDefinitions))
                );
            }

            if ($event->llm->getMaxTokens() !== null) {
                $span->setAttribute(self::GEN_AI_REQUEST_MAX_TOKENS, $event->llm->getMaxTokens());
            }

            if ($event->llm->getTemperature() !== null) {
                $span->setAttribute(self::GEN_AI_REQUEST_TEMPERATURE, $event->llm->getTemperature());
            }

            $this->llmSpans[$runId] = $span;
        });

        $dispatcher->listen(ChatModelEnd::class, function (ChatModelEnd $event): void {
            $runId = $this->resolveRunIdFromLlmContext();

            if (! isset($this->llmSpans[$runId])) {
                return;
            }

            $span = $this->llmSpans[$runId];

            if ($event->result instanceof ChatResult) {
                $usage = $event->result->usage;
                $model = $event->result->generation->message->metadata?->model;

                $span->setAttribute(self::GEN_AI_USAGE_INPUT_TOKENS, $usage->promptTokens);

                if ($usage->completionTokens !== null) {
                    $span->setAttribute(self::GEN_AI_USAGE_OUTPUT_TOKENS, $usage->completionTokens);
                }

                if ($model !== null) {
                    $span->setAttribute(self::GEN_AI_RESPONSE_MODEL, $model);
                }

                $span->setAttribute(self::GEN_AI_OUTPUT_MESSAGES, json_encode([$event->result->generation->message->toArray()]));
            }

            $span->end();

            unset($this->llmSpans[$runId]);
        });

        $dispatcher->listen(ChatModelError::class, function (ChatModelError $event): void {
            $runId = $this->resolveRunIdFromLlmContext();

            if (! isset($this->llmSpans[$runId])) {
                return;
            }

            $span = $this->llmSpans[$runId];

            $span->setStatus(StatusCode::STATUS_ERROR, $event->exception->getMessage());
            $span->recordException($event->exception);
            $span->end();

            unset($this->llmSpans[$runId]);
        });

        $dispatcher->listen(ChatModelStreamEnd::class, function (ChatModelStreamEnd $event): void {
            $runId = $this->resolveRunIdFromLlmContext();

            if (! isset($this->llmSpans[$runId])) {
                return;
            }

            $span = $this->llmSpans[$runId];
            $usage = $event->chunk->usage;

            if ($usage !== null) {
                $span->setAttribute(self::GEN_AI_USAGE_INPUT_TOKENS, $usage->promptTokens);

                if ($usage->completionTokens !== null) {
                    $span->setAttribute(self::GEN_AI_USAGE_OUTPUT_TOKENS, $usage->completionTokens);
                }
            }

            $span->end();

            unset($this->llmSpans[$runId]);
        });

        $dispatcher->listen(ToolCallStart::class, function (ToolCallStart $event) use ($tracer): void {
            $toolCallId = $event->toolCall->id;
            $toolName = $event->toolCall->function->name;

            $span = $tracer->spanBuilder('execute_tool '.$toolName)
                ->setSpanKind(SpanKind::KIND_INTERNAL)
                ->startSpan();

            $span->setAttribute(self::GEN_AI_OPERATION_NAME, 'execute_tool');
            $span->setAttribute(self::GEN_AI_TOOL_CALL_ID, $toolCallId);
            $span->setAttribute(self::GEN_AI_TOOL_NAME, $toolName);
            $span->setAttribute(self::GEN_AI_TOOL_CALL_ARGUMENTS, $event->toolCall->function->arguments);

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

            $span->setAttribute(self::GEN_AI_TOOL_CALL_RESULT, $event->toolMessage->content);

            $span->end();

            unset($this->toolSpans[$toolCallId]);
        });
    }

    /**
     * LLM events don't carry a run_id, so we use a fixed key per concurrent LLM call.
     * Since LLM calls are synchronous within a step, a single key per subscriber is sufficient.
     * For concurrent calls, users should provide their own TracerProvider with context propagation.
     */
    private function resolveRunIdFromLlmContext(): string
    {
        return 'llm_current';
    }
}
