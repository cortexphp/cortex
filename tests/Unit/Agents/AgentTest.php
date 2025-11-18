<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Cortex\Agents\Agent;
use Cortex\Events\AgentEnd;
use Cortex\Agents\Data\Step;
use Cortex\Events\AgentStart;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;

use function Cortex\Support\tool;

test('it can invoke an agent with input', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"setup":"Why did the scarecrow win an award?","punchline":"Because he was outstanding in his field!"}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        name: 'Comedian',
        prompt: 'You are a comedian. Tell me a joke about {topic}.',
        llm: $llm,
        output: [
            Schema::string('setup')->required(),
            Schema::string('punchline')->required(),
        ],
    );

    $result = $agent->invoke(input: [
        'topic' => 'farmers',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->content())->toBe([
            'setup' => 'Why did the scarecrow win an award?',
            'punchline' => 'Because he was outstanding in his field!',
        ]);
});

test('it can invoke an agent with tool calls', function (): void {
    $toolCalled = false;
    $toolArguments = null;

    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y) use (&$toolCalled, &$toolArguments): int {
            $toolCalled = true;
            $toolArguments = [
                'x' => $x,
                'y' => $y,
            ];

            return $x * $y;
        },
    );

    $llm = OpenAIChat::fake([
        // First response: LLM decides to call the tool
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_123',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'multiply',
                                    'arguments' => '{"x":3,"y":4}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
        // Second response: LLM responds after tool execution
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'The result of multiplying 3 and 4 is 12.',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        name: 'Calculator',
        prompt: 'You are a helpful calculator assistant. Use the multiply tool to calculate the answer.',
        llm: $llm,
        tools: [$multiplyTool],
    );

    $result = $agent->invoke(input: [
        'query' => 'What is 3 times 4?',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->content())->toBe('The result of multiplying 3 and 4 is 12.')
        ->and($toolCalled)->toBeTrue('Tool should have been called')
        ->and($toolArguments)->toBe([
            'x' => 3,
            'y' => 4,
        ]);
});

test('it tracks agent steps in RuntimeConfig', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y): int {
            return $x * $y;
        },
    );

    $llm = OpenAIChat::fake([
        // Step 1: LLM decides to call the tool
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_123',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'multiply',
                                    'arguments' => '{"x":5,"y":6}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
        // Step 2: LLM responds after tool execution
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'The result is 30.',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        name: 'Calculator',
        prompt: 'You are a helpful calculator assistant. Use the multiply tool to calculate the answer.',
        llm: $llm,
        tools: [$multiplyTool],
        maxSteps: 5,
    );

    $result = $agent->invoke(input: [
        'query' => 'What is 5 times 6?',
    ]);

    $runtimeConfig = $agent->getRuntimeConfig();

    expect($runtimeConfig)->not->toBeNull()
        ->and($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->content())->toBe('The result is 30.');

    // Verify steps are tracked
    $steps = $runtimeConfig->context->getSteps();
    expect($steps)->toHaveCount(2, 'Should have 2 steps (initial call + follow-up after tool call)');

    // Verify Step 1 (with tool calls)
    $step1 = $steps[0];
    expect($step1)->toBeInstanceOf(Step::class)
        ->and($step1->number)->toBe(1)
        ->and($step1->hasToolCalls())->toBeTrue('Step 1 should have tool calls')
        ->and($step1->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
        ->and($step1->toolCalls)->toHaveCount(1)
        ->and($step1->toolCalls[0]->id)->toBe('call_123')
        ->and($step1->toolCalls[0]->function->name)->toBe('multiply');

    // Verify Step 2 (final response, no tool calls)
    $step2 = $steps[1];
    expect($step2)->toBeInstanceOf(Step::class)
        ->and($step2->number)->toBe(2)
        ->and($step2->hasToolCalls())->toBeFalse('Step 2 should not have tool calls')
        ->and($step2->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
        ->and($step2->toolCalls)->toHaveCount(0);

    // Verify current_step is set to the last step
    expect($runtimeConfig->context->getCurrentStep()->number)->toBe(2);
});

test('it tracks steps correctly when agent completes without tool calls', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello, how can I help you?',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        name: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
        maxSteps: 3,
    );

    $result = $agent->invoke(input: [
        'query' => 'Hello',
    ]);

    $runtimeConfig = $agent->getRuntimeConfig();

    expect($runtimeConfig)->not->toBeNull()
        ->and($result)->toBeInstanceOf(ChatResult::class);

    // Verify steps are tracked
    $steps = $runtimeConfig->context->getSteps();
    expect($steps)->toHaveCount(1, 'Should have 1 step when no tool calls occur');

    // Verify Step 1 (no tool calls)
    $step1 = $steps[0];
    expect($step1)->toBeInstanceOf(Step::class)
        ->and($step1->number)->toBe(1)
        ->and($step1->hasToolCalls())->toBeFalse('Step 1 should not have tool calls')
        ->and($step1->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
        ->and($step1->toolCalls)->toHaveCount(0);

    // Verify current_step is set
    expect($runtimeConfig->context->getCurrentStepNumber())->toBe(1);
});

test('it dispatches AgentStart event when agent is invoked', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello, how can I help you?',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        name: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $startCalled = false;
    $startEvent = null;

    $agent->onStart(function (AgentStart $event) use ($agent, &$startCalled, &$startEvent): void {
        $startCalled = true;
        $startEvent = $event;
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->invoke(input: [
        'query' => 'Hello',
    ]);

    expect($startCalled)->toBeTrue('AgentStart event should have been dispatched')
        ->and($startEvent)->not->toBeNull('Start event should be set')
        ->and($startEvent)->toBeInstanceOf(AgentStart::class)
        ->and($startEvent?->agent)->toBe($agent)
        ->and($result)->toBeInstanceOf(ChatResult::class);
});

test('it dispatches AgentEnd event when agent completes', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello, how can I help you?',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        name: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $endCalled = false;
    $endEvent = null;

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$endCalled, &$endEvent): void {
        $endCalled = true;
        $endEvent = $event;
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->invoke(input: [
        'query' => 'Hello',
    ]);

    expect($endCalled)->toBeTrue('AgentEnd event should have been dispatched')
        ->and($endEvent)->not->toBeNull('End event should be set')
        ->and($endEvent)->toBeInstanceOf(AgentEnd::class)
        ->and($endEvent?->agent)->toBe($agent)
        ->and($endEvent?->config)->not->toBeNull('RuntimeConfig should be set')
        ->and($result)->toBeInstanceOf(ChatResult::class);
});

test('it dispatches both AgentStart and AgentEnd events in correct order', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello, how can I help you?',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        name: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $eventOrder = [];

    $agent->onStart(function (AgentStart $event) use ($agent, &$eventOrder): void {
        $eventOrder[] = 'start';
        expect($event->agent)->toBe($agent);
    });

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$eventOrder): void {
        $eventOrder[] = 'end';
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->invoke(input: [
        'query' => 'Hello',
    ]);

    expect($eventOrder)->toBe(['start', 'end'], 'Events should be dispatched in order: start, then end')
        ->and($result)->toBeInstanceOf(ChatResult::class);
});

test('it dispatches AgentStart and AgentEnd events with tool calls', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y): int {
            return $x * $y;
        },
    );

    $llm = OpenAIChat::fake([
        // First response: LLM decides to call the tool
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_123',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'multiply',
                                    'arguments' => '{"x":3,"y":4}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
        // Second response: LLM responds after tool execution
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'The result is 12.',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        name: 'Calculator',
        prompt: 'You are a helpful calculator assistant. Use the multiply tool to calculate the answer.',
        llm: $llm,
        tools: [$multiplyTool],
    );

    $startCalled = false;
    $endCalled = false;

    $agent->onStart(function (AgentStart $event) use ($agent, &$startCalled): void {
        $startCalled = true;
        expect($event->agent)->toBe($agent);
    });

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$endCalled): void {
        $endCalled = true;
        expect($event->agent)->toBe($agent);
        expect($event->config)->not->toBeNull('RuntimeConfig should be set');
    });

    $result = $agent->invoke(input: [
        'query' => 'What is 3 times 4?',
    ]);

    expect($startCalled)->toBeTrue('AgentStart event should have been dispatched')
        ->and($endCalled)->toBeTrue('AgentEnd event should have been dispatched')
        ->and($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->content())->toBe('The result is 12.');
});
