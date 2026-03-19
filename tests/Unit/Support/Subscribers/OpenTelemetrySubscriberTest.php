<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Support\Subscribers;

use ArrayObject;
use ReflectionClass;
use RuntimeException;
use Cortex\Agents\Agent;
use Cortex\LLM\Data\Usage;
use Cortex\Events\AgentEnd;
use Cortex\Events\AgentStart;
use Cortex\LLM\Data\ToolCall;
use Cortex\Events\ToolCallEnd;
use Cortex\Events\AgentStepEnd;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\MiddlewareEnd;
use Cortex\Events\ToolCallStart;
use Cortex\LLM\Drivers\FakeChat;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\MiddlewareError;
use Cortex\Events\MiddlewareStart;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Events\ChatModelStreamEnd;
use OpenTelemetry\API\Trace\StatusCode;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;
use OpenTelemetry\SDK\Trace\TracerProvider;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Agents\Middleware\AbstractMiddleware;
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Agents\Contracts\BeforePromptMiddleware;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use Cortex\Support\Events\Subscribers\Otel\OpenTelemetrySubscriber;

function makeChatResult(int $promptTokens = 100, ?int $completionTokens = 50): ChatResult
{
    $usage = new Usage(promptTokens: $promptTokens, completionTokens: $completionTokens);
    $generation = ChatGeneration::fromMessage(new AssistantMessage('Hello'));

    return new ChatResult($generation, $usage);
}

function makeTracerProvider(ArrayObject $storage): TracerProvider
{
    $exporter = new InMemoryExporter($storage);

    return new TracerProvider([new SimpleSpanProcessor($exporter)]);
}

function makeDispatcher(): InternalEventDispatcher
{
    $reflection = new ReflectionClass(InternalEventDispatcher::class);
    $instance = $reflection->newInstanceWithoutConstructor();

    $prop = $reflection->getProperty('instance');
    $prop->setValue(null, $instance);

    return $instance;
}

function makeFakeLlm(): FakeChat
{
    return new FakeChat([
        ChatGeneration::fromMessage(new AssistantMessage('Hello')),
    ]);
}

function makeAgent(): Agent
{
    return new Agent(
        id: 'test-agent',
        prompt: 'You are a test agent.',
        llm: makeFakeLlm(),
    );
}

function makeConfig(string $runId = 'run-123', string $threadId = 'thread-456'): RuntimeConfig
{
    return new RuntimeConfig(threadId: $threadId, runId: $runId);
}

describe('OpenTelemetrySubscriber', function (): void {
    beforeEach(function (): void {
        $this->storage = new ArrayObject();
        $this->tracerProvider = makeTracerProvider($this->storage);
        $this->dispatcher = makeDispatcher();
        $this->subscriber = new OpenTelemetrySubscriber($this->tracerProvider);
        $this->dispatcher->subscribe($this->subscriber);
    });

    afterEach(function (): void {
        $this->tracerProvider->shutdown();

        $reflection = new ReflectionClass(InternalEventDispatcher::class);
        $prop = $reflection->getProperty('instance');
        $prop->setValue(null, null);
    });

    describe('agent spans', function (): void {
        test('it creates an invoke_agent span on agent start and end', function (): void {
            $agent = makeAgent();
            $config = makeConfig();

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];
            expect($span->getName())->toBe('invoke_agent')
                ->and($span->getAttributes()->get('gen_ai.operation.name'))->toBe('invoke_agent')
                ->and($span->getAttributes()->get('gen_ai.agent.id'))->toBe('test-agent')
                ->and($span->getAttributes()->get('cortex.run_id'))->toBe('run-123')
                ->and($span->getAttributes()->get('gen_ai.conversation.id'))->toBe('thread-456')
                ->and($span->hasEnded())->toBeTrue();
        });

        test('it uses agent name in span name when available', function (): void {
            $agent = new Agent(
                id: 'named-agent',
                prompt: 'You are a test agent.',
                llm: makeFakeLlm(),
                name: 'My Agent',
            );
            $config = makeConfig();

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();

            expect($spans[0]->getName())->toBe('invoke_agent My Agent')
                ->and($spans[0]->getAttributes()->get('gen_ai.agent.name'))->toBe('My Agent');
        });

        test('it creates an invoke_agent span without config', function (): void {
            $agent = makeAgent();

            $this->dispatcher->dispatch(new AgentStart($agent));
            $this->dispatcher->dispatch(new AgentEnd($agent));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);
            expect($spans[0]->getName())->toBe('invoke_agent')
                ->and($spans[0]->getAttributes()->get('cortex.run_id'))->toBeNull()
                ->and($spans[0]->getAttributes()->get('gen_ai.conversation.id'))->toBeNull();
        });

        test('it does not end a span if no matching start was dispatched', function (): void {
            $agent = makeAgent();
            $config = makeConfig();

            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            expect($this->storage->getArrayCopy())->toHaveCount(0);
        });
    });

    describe('agent step spans', function (): void {
        test('it creates an agent.step span on step start and end', function (): void {
            $agent = makeAgent();
            $config = makeConfig();

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepEnd($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(2);

            $stepSpan = $spans[0];
            $agentSpan = $spans[1];

            expect($stepSpan->getName())->toBe('agent.step')
                ->and($stepSpan->getAttributes()->get('gen_ai.agent.id'))->toBe('test-agent')
                ->and($stepSpan->getAttributes()->get('cortex.run_id'))->toBe('run-123')
                ->and($stepSpan->hasEnded())->toBeTrue();

            expect($agentSpan->getName())->toBe('invoke_agent');
        });

        test('it records an exception and sets error status on step error', function (): void {
            $agent = makeAgent();
            $config = makeConfig();
            $exception = new RuntimeException('Step failed');

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepError($agent, $exception, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(2);

            $stepSpan = $spans[0];
            expect($stepSpan->getName())->toBe('agent.step')
                ->and($stepSpan->getStatus()->getCode())->toBe(StatusCode::STATUS_ERROR)
                ->and($stepSpan->getStatus()->getDescription())->toBe('Step failed')
                ->and($stepSpan->getEvents())->toHaveCount(1)
                ->and($stepSpan->getEvents()[0]->getName())->toBe('exception');
        });
    });

    describe('LLM call spans', function (): void {
        test('it creates a chat span on LLM start and end', function (): void {
            $llm = makeFakeLlm();
            $messages = MessageCollection::make([]);
            $result = makeChatResult(100, 50);

            $this->dispatcher->dispatch(new ChatModelStart($llm, $messages));
            $this->dispatcher->dispatch(new ChatModelEnd($llm, $result));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];
            expect($span->getName())->toBe('chat fake-model')
                ->and($span->getAttributes()->get('gen_ai.operation.name'))->toBe('chat')
                ->and($span->getAttributes()->get('gen_ai.system'))->toBe('openai')
                ->and($span->getAttributes()->get('gen_ai.provider.name'))->toBe('openai')
                ->and($span->getAttributes()->get('gen_ai.request.model'))->toBe('fake-model')
                ->and($span->getAttributes()->get('gen_ai.usage.input_tokens'))->toBe(100)
                ->and($span->getAttributes()->get('gen_ai.usage.output_tokens'))->toBe(50)
                ->and($span->hasEnded())->toBeTrue();
        });

        test('it records exception and sets error status on LLM error', function (): void {
            $llm = makeFakeLlm();
            $messages = MessageCollection::make([]);
            $exception = new RuntimeException('API timeout');

            $this->dispatcher->dispatch(new ChatModelStart($llm, $messages));
            $this->dispatcher->dispatch(new ChatModelError($llm, [], $exception));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];
            expect($span->getName())->toBe('chat fake-model')
                ->and($span->getStatus()->getCode())->toBe(StatusCode::STATUS_ERROR)
                ->and($span->getStatus()->getDescription())->toBe('API timeout')
                ->and($span->getEvents())->toHaveCount(1)
                ->and($span->getEvents()[0]->getName())->toBe('exception');
        });

        test('it does not set output tokens attribute when completion tokens is null', function (): void {
            $llm = makeFakeLlm();
            $messages = MessageCollection::make([]);
            $result = makeChatResult(100, null);

            $this->dispatcher->dispatch(new ChatModelStart($llm, $messages));
            $this->dispatcher->dispatch(new ChatModelEnd($llm, $result));

            $spans = $this->storage->getArrayCopy();
            $span = $spans[0];

            expect($span->getAttributes()->get('gen_ai.usage.input_tokens'))->toBe(100)
                ->and($span->getAttributes()->get('gen_ai.usage.output_tokens'))->toBeNull();
        });

        test('it closes the chat_model.call span on stream end with usage', function (): void {
            $llm = makeFakeLlm();
            $messages = MessageCollection::make([]);
            $usage = new Usage(promptTokens: 80, completionTokens: 40);
            $chunk = new ChatGenerationChunk(type: ChunkType::ChatModelEnd, usage: $usage, isFinal: true);

            $this->dispatcher->dispatch(new ChatModelStart($llm, $messages));
            $this->dispatcher->dispatch(new ChatModelStreamEnd($llm, $chunk));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];
            expect($span->getName())->toBe('chat fake-model')
                ->and($span->getAttributes()->get('gen_ai.usage.input_tokens'))->toBe(80)
                ->and($span->getAttributes()->get('gen_ai.usage.output_tokens'))->toBe(40)
                ->and($span->hasEnded())->toBeTrue();
        });

        test('it closes the chat span on stream end without usage', function (): void {
            $llm = makeFakeLlm();
            $messages = MessageCollection::make([]);
            $chunk = new ChatGenerationChunk(type: ChunkType::ChatModelEnd, isFinal: true);

            $this->dispatcher->dispatch(new ChatModelStart($llm, $messages));
            $this->dispatcher->dispatch(new ChatModelStreamEnd($llm, $chunk));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);
            expect($spans[0]->hasEnded())->toBeTrue()
                ->and($spans[0]->getAttributes()->get('gen_ai.usage.input_tokens'))->toBeNull();
        });
    });

    describe('tool call spans', function (): void {
        test('it creates an execute_tool span on tool start and end', function (): void {
            $config = makeConfig();
            $toolCall = new ToolCall(
                id: 'call-abc123',
                function: new FunctionCall('search', [
                    'query' => 'test',
                ]),
            );
            $toolMessage = new ToolMessage('result', 'call-abc123', 'search');

            $this->dispatcher->dispatch(new ToolCallStart($toolCall, $config));
            $this->dispatcher->dispatch(new ToolCallEnd($toolMessage, $config));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];

            expect($span->getName())->toBe('execute_tool search')
                ->and($span->getAttributes()->get('gen_ai.operation.name'))->toBe('execute_tool')
                ->and($span->getAttributes()->get('gen_ai.tool.name'))->toBe('search')
                ->and($span->getAttributes()->get('gen_ai.tool.call.id'))->toBe('call-abc123')
                ->and($span->getAttributes()->get('cortex.run_id'))->toBe('run-123')
                ->and($span->hasEnded())->toBeTrue();
        });

        test('it handles multiple concurrent tool calls independently', function (): void {
            $config = makeConfig();
            $toolCall1 = new ToolCall(id: 'call-1', function: new FunctionCall('search', []));
            $toolCall2 = new ToolCall(id: 'call-2', function: new FunctionCall('calculator', []));
            $toolMessage1 = new ToolMessage('result1', 'call-1');
            $toolMessage2 = new ToolMessage('result2', 'call-2');

            $this->dispatcher->dispatch(new ToolCallStart($toolCall1, $config));
            $this->dispatcher->dispatch(new ToolCallStart($toolCall2, $config));
            $this->dispatcher->dispatch(new ToolCallEnd($toolMessage1, $config));
            $this->dispatcher->dispatch(new ToolCallEnd($toolMessage2, $config));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(2);

            $names = array_map(fn($s) => $s->getAttributes()->get('gen_ai.tool.name'), $spans);
            expect($names)->toContain('search')
                ->toContain('calculator');
        });

        test('it does not end a tool span if no matching start was dispatched', function (): void {
            $toolMessage = new ToolMessage('result', 'nonexistent-id');

            $this->dispatcher->dispatch(new ToolCallEnd($toolMessage));

            expect($this->storage->getArrayCopy())->toHaveCount(0);
        });
    });

    describe('span hierarchy', function (): void {
        test('step span is a child of agent span', function (): void {
            $agent = makeAgent();
            $config = makeConfig();

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepEnd($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();
            expect($spans)->toHaveCount(2);

            $stepSpan = $spans[0];
            $agentSpan = $spans[1];

            expect($stepSpan->getParentSpanId())->toBe($agentSpan->getSpanId());
        });

        test('LLM span is a child of step span', function (): void {
            $agent = makeAgent();
            $config = makeConfig();
            $llm = makeFakeLlm();
            $messages = MessageCollection::make([]);
            $result = makeChatResult(10, 5);

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepStart($agent, $config));
            $this->dispatcher->dispatch(new ChatModelStart($llm, $messages));
            $this->dispatcher->dispatch(new ChatModelEnd($llm, $result));
            $this->dispatcher->dispatch(new AgentStepEnd($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();
            expect($spans)->toHaveCount(3);

            $llmSpan = $spans[0];
            $stepSpan = $spans[1];
            $agentSpan = $spans[2];

            expect($llmSpan->getName())->toBe('chat fake-model')
                ->and($stepSpan->getName())->toBe('agent.step')
                ->and($agentSpan->getName())->toBe('invoke_agent');

            expect($llmSpan->getParentSpanId())->toBe($stepSpan->getSpanId())
                ->and($stepSpan->getParentSpanId())->toBe($agentSpan->getSpanId());
        });

        test('tool span is a child of step span', function (): void {
            $agent = makeAgent();
            $config = makeConfig();
            $toolCall = new ToolCall(id: 'call-1', function: new FunctionCall('search', []));
            $toolMessage = new ToolMessage('result', 'call-1');

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepStart($agent, $config));
            $this->dispatcher->dispatch(new ToolCallStart($toolCall, $config));
            $this->dispatcher->dispatch(new ToolCallEnd($toolMessage, $config));
            $this->dispatcher->dispatch(new AgentStepEnd($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();
            expect($spans)->toHaveCount(3);

            $toolSpan = $spans[0];
            $stepSpan = $spans[1];

            expect($toolSpan->getName())->toBe('execute_tool search')
                ->and($toolSpan->getParentSpanId())->toBe($stepSpan->getSpanId());
        });
    });

    describe('middleware spans', function (): void {
        test('it creates a middleware span on start and end', function (): void {
            $config = makeConfig();
            $middleware = new class () extends AbstractMiddleware implements BeforePromptMiddleware {};

            $this->dispatcher->dispatch(new MiddlewareStart($middleware, $config, 'beforePrompt'));
            $this->dispatcher->dispatch(new MiddlewareEnd($middleware, $config, 'beforePrompt'));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];
            expect($span->getName())->toStartWith('beforePrompt ')
                ->and($span->getAttributes()->get('cortex.middleware.class'))->toBe($middleware::class)
                ->and($span->getAttributes()->get('cortex.middleware.hook'))->toBe('beforePrompt')
                ->and($span->getAttributes()->get('cortex.run_id'))->toBe('run-123')
                ->and($span->hasEnded())->toBeTrue();
        });

        test('it records exception and sets error status on middleware error', function (): void {
            $config = makeConfig();
            $middleware = new class () extends AbstractMiddleware implements BeforePromptMiddleware {};
            $exception = new RuntimeException('Middleware failed');

            $this->dispatcher->dispatch(new MiddlewareStart($middleware, $config, 'beforePrompt'));
            $this->dispatcher->dispatch(new MiddlewareError($middleware, $config, 'beforePrompt', $exception));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(1);

            $span = $spans[0];
            expect($span->getStatus()->getCode())->toBe(StatusCode::STATUS_ERROR)
                ->and($span->getStatus()->getDescription())->toBe('Middleware failed')
                ->and($span->getEvents())->toHaveCount(1)
                ->and($span->getEvents()[0]->getName())->toBe('exception');
        });

        test('middleware span is a child of step span', function (): void {
            $agent = makeAgent();
            $config = makeConfig();
            $middleware = new class () extends AbstractMiddleware implements BeforePromptMiddleware {};

            $this->dispatcher->dispatch(new AgentStart($agent, $config));
            $this->dispatcher->dispatch(new AgentStepStart($agent, $config));
            $this->dispatcher->dispatch(new MiddlewareStart($middleware, $config, 'beforePrompt'));
            $this->dispatcher->dispatch(new MiddlewareEnd($middleware, $config, 'beforePrompt'));
            $this->dispatcher->dispatch(new AgentStepEnd($agent, $config));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config));

            $spans = $this->storage->getArrayCopy();
            expect($spans)->toHaveCount(3);

            $middlewareSpan = $spans[0];
            $stepSpan = $spans[1];

            expect($middlewareSpan->getParentSpanId())->toBe($stepSpan->getSpanId());
        });

        test('it does not end a span if no matching start was dispatched', function (): void {
            $config = makeConfig();
            $middleware = new class () extends AbstractMiddleware implements BeforePromptMiddleware {};

            $this->dispatcher->dispatch(new MiddlewareEnd($middleware, $config, 'beforePrompt'));

            expect($this->storage->getArrayCopy())->toHaveCount(0);
        });
    });

    describe('multiple sequential runs', function (): void {
        test('it tracks spans independently per run_id for sequential runs', function (): void {
            $agent = makeAgent();
            $config1 = makeConfig('run-1', 'thread-1');
            $config2 = makeConfig('run-2', 'thread-2');

            $this->dispatcher->dispatch(new AgentStart($agent, $config1));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config1));

            $this->dispatcher->dispatch(new AgentStart($agent, $config2));
            $this->dispatcher->dispatch(new AgentEnd($agent, $config2));

            $spans = $this->storage->getArrayCopy();

            expect($spans)->toHaveCount(2);

            $runIds = array_map(fn($s) => $s->getAttributes()->get('cortex.run_id'), $spans);
            expect($runIds)->toContain('run-1')
                ->toContain('run-2');
        });
    });
});
