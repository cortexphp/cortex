<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Cortex\Cortex;
use RuntimeException;
use Cortex\Agents\Agent;
use Cortex\LLM\Data\Usage;
use Cortex\Events\AgentEnd;
use Illuminate\Support\Str;
use Cortex\Agents\Data\Step;
use Cortex\Events\AgentStart;
use Cortex\JsonSchema\Schema;
use OpenAI\Testing\ClientFake;
use Cortex\Events\AgentStepEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\AgentStepError;
use Cortex\Events\AgentStepStart;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\JsonSchema\Exceptions\SchemaException;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;
use OpenAI\Responses\Chat\CreateStreamedResponse as ChatCreateStreamedResponse;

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
        id: 'Comedian',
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

test('it can invoke and stream with string or UserMessage', function (): void {
    $llm = OpenAIChat::fake([
        // Response for invoke with string
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello!',
                    ],
                ],
            ],
        ]),
        // Response for invoke with UserMessage
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hi there!',
                    ],
                ],
            ],
        ]),
        // Response for stream with string
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
        // Response for stream with UserMessage
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    // Test invoke with string
    $result1 = $agent->invoke('Hello');
    expect($result1)->toBeInstanceOf(ChatResult::class)
        ->and($result1->content())->toBe('Hello!');

    // Test invoke with UserMessage
    $result2 = $agent->invoke(new UserMessage('Hi there'));
    expect($result2)->toBeInstanceOf(ChatResult::class)
        ->and($result2->content())->toBe('Hi there!');

    // Test stream with string
    $result3 = $agent->stream('How are you?');
    expect($result3)->toBeInstanceOf(ChatStreamResult::class);

    // Test stream with UserMessage
    $result4 = $agent->stream(new UserMessage('Tell me something'));
    expect($result4)->toBeInstanceOf(ChatStreamResult::class);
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
        id: 'Calculator',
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
            'usage' => [
                'prompt_tokens' => 50,
                'completion_tokens' => 30,
                'total_tokens' => 80,
            ],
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
            'usage' => [
                'prompt_tokens' => 60,
                'completion_tokens' => 25,
                'total_tokens' => 85,
            ],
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
        id: 'Calculator',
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

    // Verify usage is tracked per step
    expect($step1->usage)->not->toBeNull('Step 1 should have usage')
        ->and($step1->usage->promptTokens)->toBe(50)
        ->and($step1->usage->completionTokens)->toBe(30)
        ->and($step1->usage->totalTokens)->toBe(80);

    expect($step2->usage)->not->toBeNull('Step 2 should have usage')
        ->and($step2->usage->promptTokens)->toBe(60)
        ->and($step2->usage->completionTokens)->toBe(25)
        ->and($step2->usage->totalTokens)->toBe(85);

    // Verify total usage is accumulated correctly
    $totalUsage = $agent->getTotalUsage();
    expect($totalUsage)->toBeInstanceOf(Usage::class)
        ->and($totalUsage->promptTokens)->toBe(110, 'Total prompt tokens should be sum of both steps (50 + 60)')
        ->and($totalUsage->completionTokens)->toBe(55, 'Total completion tokens should be sum of both steps (30 + 25)')
        ->and($totalUsage->totalTokens)->toBe(165, 'Total tokens should be sum of both steps (80 + 85)');

    // Verify usage is also accessible via context
    $contextUsage = $runtimeConfig->context->getUsageSoFar();
    expect($contextUsage->promptTokens)->toBe(110)
        ->and($contextUsage->completionTokens)->toBe(55)
        ->and($contextUsage->totalTokens)->toBe(165);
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
        id: 'Helper',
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
        id: 'Helper',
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
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $endCalled = 0;
    $endEvent = null;

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$endCalled, &$endEvent): void {
        $endCalled++;
        $endEvent = $event;
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->invoke(input: [
        'query' => 'Hello',
    ]);

    expect($endCalled)->toBe(1, 'AgentEnd event should have been dispatched')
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
        id: 'Helper',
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
        id: 'Calculator',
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

test('it interleaves step start and end chunks with LLM stream chunks', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $result = $agent->stream(input: [
        'query' => 'Hello, how are you?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Collect all chunks
    $chunks = [];
    foreach ($result as $chunk) {
        $chunks[] = $chunk;
    }

    // Verify we have chunks
    expect($chunks)->not->toBeEmpty('Should have at least some chunks');

    // Verify ordering: RunStart should be first, then StepStart
    $firstChunk = $chunks[0];
    expect($firstChunk)->toBeInstanceOf(ChatGenerationChunk::class)
        ->and($firstChunk->type)->toBe(ChunkType::RunStart);

    // StepStart should be second
    $secondChunk = $chunks[1];
    expect($secondChunk)->toBeInstanceOf(ChatGenerationChunk::class)
        ->and($secondChunk->type)->toBe(ChunkType::StepStart);

    // Verify StepEnd appears after all LLM chunks
    // Find the last chunk that is not StepEnd (should be the last LLM chunk)
    $lastLLMChunkIndex = null;
    for ($i = count($chunks) - 1; $i >= 0; $i--) {
        if ($chunks[$i]->type !== ChunkType::StepEnd) {
            $lastLLMChunkIndex = $i;
            break;
        }
    }

    expect($lastLLMChunkIndex)->not->toBeNull('Should have LLM chunks');

    // Verify RunEnd is the last chunk (StepEnd should be second to last)
    $lastChunk = $chunks[count($chunks) - 1];
    expect($lastChunk)->toBeInstanceOf(ChatGenerationChunk::class)
        ->and($lastChunk->type)->toBe(ChunkType::RunEnd);

    // StepEnd should be second to last
    $secondLastChunk = $chunks[count($chunks) - 2];
    expect($secondLastChunk)->toBeInstanceOf(ChatGenerationChunk::class)
        ->and($secondLastChunk->type)->toBe(ChunkType::StepEnd);

    // Verify there are LLM chunks between StepStart and StepEnd
    $llmChunks = array_filter($chunks, fn(ChatGenerationChunk $chunk): bool => $chunk->type !== ChunkType::StepStart && $chunk->type !== ChunkType::StepEnd);
    expect($llmChunks)->not->toBeEmpty('Should have LLM chunks between step markers');
    $finalChunk = array_find($llmChunks, fn($chunk): bool => $chunk instanceof ChatGenerationChunk && $chunk->isFinal);

    expect($finalChunk)->not->toBeNull('Should have a final chunk')
        ->and($finalChunk->textSoFar())->toContain('Hello!')
        ->and($finalChunk->textSoFar())->toContain('program')
        ->and($finalChunk->textSoFar())->toContain('assist you today');
});

test('it dispatches AgentStart and AgentEnd events only once when streaming', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $startCalled = 0;
    $endCalled = 0;
    $startEvent = null;
    $endEvent = null;

    $agent->onStart(function (AgentStart $event) use ($agent, &$startCalled, &$startEvent): void {
        $startCalled++;
        $startEvent = $event;
        expect($event->agent)->toBe($agent);
    });

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$endCalled, &$endEvent): void {
        $endCalled++;
        $endEvent = $event;
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->stream(input: [
        'query' => 'Hello, how are you?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Consume the stream to trigger all events
    $chunks = [];
    foreach ($result as $chunk) {
        $chunks[] = $chunk;
    }

    // Verify events were dispatched exactly once
    expect($startCalled)->toBe(1, 'AgentStart should be dispatched exactly once')
        ->and($endCalled)->toBe(1, 'AgentEnd should be dispatched exactly once')
        ->and($startEvent)->not->toBeNull('Start event should be set')
        ->and($endEvent)->not->toBeNull('End event should be set')
        ->and($startEvent)->toBeInstanceOf(AgentStart::class)
        ->and($endEvent)->toBeInstanceOf(AgentEnd::class);

    if ($endEvent !== null) {
        expect($endEvent->config)->not->toBeNull('RuntimeConfig should be set in end event');
    }
});

test('it dispatches AgentStart and AgentEnd events only once when streaming with multiple chunks', function (): void {
    // This test verifies that even when consuming many chunks from the stream,
    // AgentStart and AgentEnd are only dispatched once
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $startCalled = 0;
    $endCalled = 0;

    $agent->onStart(function (AgentStart $event) use ($agent, &$startCalled): void {
        $startCalled++;
        expect($event->agent)->toBe($agent);
    });

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$endCalled): void {
        $endCalled++;
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->stream(input: [
        'query' => 'Hello, how are you?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Consume chunks one by one to simulate real streaming consumption
    $chunkCount = 0;
    foreach ($result as $chunk) {
        $chunkCount++;
        // Verify events haven't been called multiple times during consumption
        expect($startCalled)->toBeLessThanOrEqual(1, sprintf('AgentStart should not be called more than once, but was called %d times after %d chunks', $startCalled, $chunkCount));
        expect($endCalled)->toBeLessThanOrEqual(1, sprintf('AgentEnd should not be called more than once, but was called %d times after %d chunks', $endCalled, $chunkCount));
    }

    // Verify final counts after stream is fully consumed
    expect($chunkCount)->toBeGreaterThan(0, 'Should have consumed some chunks')
        ->and($startCalled)->toBe(1, 'AgentStart should be dispatched exactly once')
        ->and($endCalled)->toBe(1, 'AgentEnd should be dispatched exactly once');
});

test('it dispatches AgentStart, AgentEnd, AgentStepStart, and AgentStepEnd events only once when streaming with tool calls and multiple steps', function (): void {
    // This test verifies that even with multiple steps (tool call + final response),
    // AgentStart, AgentEnd, AgentStepStart, and AgentStepEnd are only dispatched exactly once.
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y): int {
            return $x * $y;
        },
    );

    $llm = OpenAIChat::fake([
        // First response: LLM decides to call the tool (streaming with tool calls)
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream-tool-calls.txt', 'r')),
        // Second response: LLM responds after tool execution (streaming)
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        id: 'Calculator',
        prompt: 'You are a helpful calculator assistant. Use the multiply tool to calculate the answer.',
        llm: $llm,
        tools: [$multiplyTool],
    );

    $startCalled = 0;
    $endCalled = 0;
    $stepStartCalled = 0;
    $stepEndCalled = 0;

    $agent->onStart(function (AgentStart $event) use ($agent, &$startCalled): void {
        $startCalled++;
        expect($event->agent)->toBe($agent);
    });

    $agent->onEnd(function (AgentEnd $event) use ($agent, &$endCalled): void {
        $endCalled++;
        expect($event->agent)->toBe($agent);
    });

    $agent->onStepStart(function (AgentStepStart $event) use ($agent, &$stepStartCalled): void {
        $stepStartCalled++;
        expect($event->agent)->toBe($agent);
    });

    $agent->onStepEnd(function (AgentStepEnd $event) use ($agent, &$stepEndCalled): void {
        $stepEndCalled++;
        expect($event->agent)->toBe($agent);
    });

    $result = $agent->stream(input: [
        'query' => 'What is 3 times 4?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Consume chunks one by one to simulate real streaming consumption
    $chunkCount = 0;
    foreach ($result as $chunk) {
        $chunkCount++;
        // Verify events haven't been called multiple times during consumption
        expect($startCalled)->toBeLessThanOrEqual(1, sprintf('AgentStart should not be called more than once, but was called %d times after %d chunks', $startCalled, $chunkCount));
        expect($endCalled)->toBeLessThanOrEqual(1, sprintf('AgentEnd should not be called more than once, but was called %d times after %d chunks', $endCalled, $chunkCount));
    }

    // Verify final counts after stream is fully consumed
    expect($chunkCount)->toBeGreaterThan(0, 'Should have consumed some chunks')
        ->and($startCalled)->toBe(1, 'AgentStart should be dispatched exactly once even with multiple steps')
        ->and($endCalled)->toBe(1, 'AgentEnd should be dispatched exactly once even with multiple steps')
        ->and($stepStartCalled)->toBe(2, 'AgentStepStart should be dispatched exactly twice even with multiple steps')
        ->and($stepEndCalled)->toBe(2, 'AgentStepEnd should be dispatched exactly twice even with multiple steps');

    // Verify runtime config shows multiple steps
    $runtimeConfig = $agent->getRuntimeConfig();
    expect($runtimeConfig)->not->toBeNull()
        ->and($runtimeConfig->context->getSteps())->toHaveCount(2, 'Should have 2 steps (tool call + final response)');
});

test('it dispatches step events in correct order relative to chunks when streaming', function (): void {
    // This test verifies that:
    // - StepStart events fire BEFORE the step_start chunk is received by consumers
    // - StepEnd events fire AFTER the step_end chunk is received by consumers
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    $eventLog = [];

    $agent->onStepStart(function (AgentStepStart $event) use (&$eventLog): void {
        $eventLog[] = 'step_start_event';
    });

    $agent->onStepEnd(function (AgentStepEnd $event) use (&$eventLog): void {
        $eventLog[] = 'step_end_event';
    });

    $result = $agent->stream(input: [
        'query' => 'Hello, how are you?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Consume chunks and log when we receive step chunks
    foreach ($result as $chunk) {
        if ($chunk->type === ChunkType::StepStart) {
            $eventLog[] = 'step_start_chunk';
        } elseif ($chunk->type === ChunkType::StepEnd) {
            $eventLog[] = 'step_end_chunk';
        }
    }

    // Verify the order:
    // 1. StepStart event should fire BEFORE the step_start chunk is received
    // 2. StepEnd chunk should be received BEFORE the step_end event fires
    expect($eventLog)->toContain('step_start_event')
        ->and($eventLog)->toContain('step_start_chunk')
        ->and($eventLog)->toContain('step_end_chunk')
        ->and($eventLog)->toContain('step_end_event');

    $stepStartEventIndex = array_search('step_start_event', $eventLog, true);
    $stepStartChunkIndex = array_search('step_start_chunk', $eventLog, true);
    $stepEndChunkIndex = array_search('step_end_chunk', $eventLog, true);
    $stepEndEventIndex = array_search('step_end_event', $eventLog, true);

    expect($stepStartEventIndex)->toBeLessThan($stepStartChunkIndex, 'StepStart event should fire before step_start chunk is received')
        ->and($stepEndChunkIndex)->toBeLessThan($stepEndEventIndex, 'step_end chunk should be received before StepEnd event fires');
});

test('it emits tool_output_end chunk after tool_input_end but before step_end when streaming with tool calls', function (): void {
    // This test verifies the chunk ordering:
    // - tool_input_end appears first (when tool call is complete)
    // - tool_output_end appears after tool_input_end (after tool execution)
    // - step_end appears after tool_output_end (end of the step)
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y): int {
            return $x * $y;
        },
    );

    $llm = OpenAIChat::fake([
        // First response: LLM decides to call the tool (streaming with tool calls)
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream-tool-calls.txt', 'r')),
        // Second response: LLM responds after tool execution (streaming)
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        id: 'Calculator',
        prompt: 'You are a helpful calculator assistant. Use the multiply tool to calculate the answer.',
        llm: $llm,
        tools: [$multiplyTool],
    );

    $result = $agent->stream(input: [
        'query' => 'What is 3 times 4?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Collect all chunks
    $chunks = [];
    foreach ($result as $chunk) {
        $chunks[] = $chunk;
    }

    // Find indices of the relevant chunks for the first step (with tool calls)
    $toolInputEndIndex = null;
    $toolOutputEndIndex = null;
    $firstStepEndIndex = null;

    foreach ($chunks as $index => $chunk) {
        if ($chunk->type === ChunkType::ToolInputEnd && $toolInputEndIndex === null) {
            $toolInputEndIndex = $index;
            expect($chunk->message)->toBeInstanceOf(AssistantMessage::class)
                ->and($chunk->message->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
                ->and($chunk->message->toolCalls)->toHaveCount(1)
                ->and($chunk->message->toolCalls[0]->function->name)->toBe('multiply')
                ->and($chunk->message->toolCalls[0]->function->arguments)->toBe([
                    'x' => 3,
                    'y' => 4,
                ]);
        }

        if ($chunk->type === ChunkType::ToolOutputEnd && $toolOutputEndIndex === null) {
            $toolOutputEndIndex = $index;
            expect($chunk->message)->toBeInstanceOf(ToolMessage::class)
                ->and($chunk->message->content())->toBe('12');
        }

        if ($chunk->type === ChunkType::StepEnd && $firstStepEndIndex === null) {
            $firstStepEndIndex = $index;
        }
    }

    // Verify all chunks exist
    expect($toolInputEndIndex)->not->toBeNull('Should have tool_input_end chunk')
        ->and($toolOutputEndIndex)->not->toBeNull('Should have tool_output_end chunk')
        ->and($firstStepEndIndex)->not->toBeNull('Should have step_end chunk');

    // Verify ordering: tool_input_end < tool_output_end < step_end
    expect($toolInputEndIndex)->toBeLessThan($toolOutputEndIndex, 'tool_input_end should appear before tool_output_end')
        ->and($toolOutputEndIndex)->toBeLessThan($firstStepEndIndex, 'tool_output_end should appear before step_end');
});

test('agent memory is initialized with prompt messages and avoids duplication in LLM call', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello there!',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o-mini');

    $agent = new Agent(
        id: 'Test Agent',
        prompt: Cortex::prompt([
            new SystemMessage('You are a helpful assistant.'),
            new UserMessage('What is the weather in {location}?'),
        ])->build(),
        llm: $llm,
    );

    // 1. Verify Memory Initialization
    $memoryMessages = $agent->getMemory()->getMessages();
    expect($memoryMessages)->toHaveCount(2)
        ->and($memoryMessages[0]->role()->value)->toBe('system')
        ->and($memoryMessages[0]->content())->toBe('You are a helpful assistant.')
        ->and($memoryMessages[1]->role()->value)->toBe('user')
        ->and($memoryMessages[1]->content())->toBe('What is the weather in {location}?');

    // 2. Verify InputSchema is Preserved and Necessary
    // After Agent modifies the prompt to only contain MessagePlaceholder, the schema must be preserved
    // because defaultInputSchema() would calculate from current messages (only placeholder) and have no required properties
    $prompt = $agent->getPrompt();

    expect($prompt->messages)->toHaveCount(1)
        ->and($prompt->messages->first())->toBeInstanceOf(MessagePlaceholder::class)
        ->and($prompt->inputSchema)->not->toBeNull('InputSchema should be preserved');

    // Verify preserved schema still requires 'location'
    expect(function () use ($prompt): void {
        $prompt->inputSchema->validate([]);
    })->toThrow(SchemaException::class);

    // Verify that without preserved schema, defaultInputSchema() would have no required properties
    $promptWithoutSchema = clone $prompt;
    $promptWithoutSchema->inputSchema = null;

    $defaultSchema = $promptWithoutSchema->defaultInputSchema();

    expect($defaultSchema->getPropertyKeys())->toBeEmpty('Without preserved schema, defaultInputSchema() should have no properties');
    expect(function () use ($defaultSchema): void {
        $defaultSchema->validate([
            'location' => 'Manchester',
        ]);
    })->not->toThrow(SchemaException::class, 'Empty schema should accept any input');

    // 3. Verify No Duplication in LLM Call
    $agent->invoke(input: [
        'location' => 'Manchester',
    ]);

    /** @var ClientFake $fakeClient */
    $fakeClient = $llm->getClient();
    $capturedParams = null;

    $fakeClient->chat()->assertSent(function (string $method, array $parameters) use (&$capturedParams): bool {
        $capturedParams = $parameters;

        return true;
    });

    $sentMessages = $capturedParams['messages'];
    expect($sentMessages)->toHaveCount(2) // Should be 2, NOT 4
        ->and($sentMessages[0]['role'])->toBe('system')
        ->and($sentMessages[0]['content'])->toBe('You are a helpful assistant.')
        ->and($sentMessages[1]['role'])->toBe('user')
        ->and($sentMessages[1]['content'])->toBe('What is the weather in Manchester?');

    // 4. Verify Assistant Message is Added to Memory
    $memoryMessagesAfterInvoke = $agent->getMemory()->getMessages();
    expect($memoryMessagesAfterInvoke)->toHaveCount(3, 'Memory should contain system, user, and assistant messages')
        ->and($memoryMessagesAfterInvoke[0]->role()->value)->toBe('system')
        ->and($memoryMessagesAfterInvoke[0]->content())->toBe('You are a helpful assistant.')
        ->and($memoryMessagesAfterInvoke[1]->role()->value)->toBe('user')
        ->and($memoryMessagesAfterInvoke[1]->content())->toBe('What is the weather in Manchester?')
        ->and($memoryMessagesAfterInvoke[2]->role()->value)->toBe('assistant')
        ->and($memoryMessagesAfterInvoke[2]->content())->toBe('Hello there!');

    // 5. Verify Step Has Assistant Message Set
    $runtimeConfig = $agent->getRuntimeConfig();
    expect($runtimeConfig)->not->toBeNull();

    $step = $runtimeConfig->context->getCurrentStep();
    expect($step->message)->not->toBeNull('Step should have assistant message')
        ->and($step->message)->toBeInstanceOf(AssistantMessage::class)
        ->and($step->message->content())->toBe('Hello there!');

    // 6. Verify Message History in Context is Updated
    $messageHistory = $runtimeConfig->context->getMessageHistory();
    expect($messageHistory)->toHaveCount(3, 'Message history should contain all messages')
        ->and($messageHistory[2]->role()->value)->toBe('assistant')
        ->and($messageHistory[2]->content())->toBe('Hello there!');
});

test('thread id from RuntimeConfig is passed through to memory instance', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello!',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    // Create a RuntimeConfig with a specific thread ID
    $customThreadId = 'test-thread-' . Str::uuid7()->toString();
    $runtimeConfig = new RuntimeConfig(threadId: $customThreadId);

    // Invoke the agent with the custom RuntimeConfig
    $agent->invoke(
        input: [
            'query' => 'Hello',
        ],
        config: $runtimeConfig,
    );

    // Verify the memory instance has the correct thread ID
    $memory = $agent->getMemory();
    expect($memory->getThreadId())->toBe($customThreadId, 'Memory should have the thread ID from RuntimeConfig');

    // Verify the RuntimeConfig also maintains the same thread ID
    expect($agent->getRuntimeConfig()->threadId)->toBe($customThreadId, 'RuntimeConfig should maintain the thread ID');
});

test('thread id is generated when not provided in RuntimeConfig', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello!',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    // Invoke without providing a RuntimeConfig (or with one without a threadId)
    $agent->invoke(input: [
        'query' => 'Hello',
    ]);

    // Verify the memory instance has a thread ID (should be auto-generated)
    $memory = $agent->getMemory();
    $threadId = $memory->getThreadId();

    expect($threadId)->not->toBeEmpty('Memory should have a generated thread ID')
        ->and($threadId)->toBeString();

    // Verify the RuntimeConfig has the same thread ID
    $runtimeConfig = $agent->getRuntimeConfig();
    expect($runtimeConfig->threadId)->toBe($threadId, 'RuntimeConfig should have the same thread ID as memory');
});

test('thread id persists across multiple invocations with same RuntimeConfig', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'First response',
                    ],
                ],
            ],
        ]),
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Second response',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = new Agent(
        id: 'Helper',
        prompt: 'You are a helpful assistant.',
        llm: $llm,
    );

    // Create a RuntimeConfig with a specific thread ID
    $customThreadId = 'persistent-thread-' . Str::uuid7()->toString();
    $runtimeConfig = new RuntimeConfig(threadId: $customThreadId);

    // First invocation
    $agent->invoke(
        input: [
            'query' => 'First message',
        ],
        config: $runtimeConfig,
    );

    $threadIdAfterFirst = $agent->getMemory()->getThreadId();
    expect($threadIdAfterFirst)->toBe($customThreadId, 'Thread ID should match after first invocation');

    // Second invocation with the same RuntimeConfig
    $agent->invoke(
        input: [
            'query' => 'Second message',
        ],
        config: $runtimeConfig,
    );

    $threadIdAfterSecond = $agent->getMemory()->getThreadId();
    expect($threadIdAfterSecond)->toBe($customThreadId, 'Thread ID should persist across invocations')
        ->and($threadIdAfterSecond)->toBe($threadIdAfterFirst, 'Thread ID should remain the same')
        ->and($runtimeConfig->threadId)->toBe($customThreadId, 'RuntimeConfig thread ID should remain unchanged');
});

test('it can use an agent as a tool with asTool method', function (): void {
    // Create LLM for the sub-agent (translator)
    $translatorLlm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Bonjour le monde!',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    // Create a sub-agent that will be used as a tool
    $translatorAgent = new Agent(
        id: 'translator',
        prompt: 'Translate the following text to {target_language}: {text}',
        llm: $translatorLlm,
    );

    // Wrap the agent as a tool
    $translatorTool = $translatorAgent->asTool(
        name: 'translate',
        description: 'Translate text to another language.',
    );

    // Create LLM for the main agent
    $mainLlm = OpenAIChat::fake([
        // First response: Main agent decides to call the translator tool
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_translate_123',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'translate',
                                    'arguments' => '{"target_language":"French","text":"Hello world!"}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
        // Second response: Main agent responds with the translation result
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'The translation of "Hello world!" to French is: Bonjour le monde!',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $mainLlm->addFeature(ModelFeature::ToolCalling);

    // Create the main agent that uses the translator as a tool
    $mainAgent = new Agent(
        id: 'Assistant',
        prompt: 'You are a helpful assistant that can translate text using the translate tool.',
        llm: $mainLlm,
        tools: [$translatorTool],
    );

    $result = $mainAgent->invoke(input: [
        'query' => 'Please translate "Hello world!" to French.',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->content())->toBe('The translation of "Hello world!" to French is: Bonjour le monde!');

    // Verify the translator agent was invoked (check its memory has messages)
    $translatorMemory = $translatorAgent->getMemory()->getMessages();
    expect($translatorMemory)->toHaveCount(2, 'Translator agent should have user message and assistant response')
        ->and($translatorMemory[0]->content())->toContain('Hello world!')
        ->and($translatorMemory[0]->content())->toContain('French')
        ->and($translatorMemory[1]->content())->toBe('Bonjour le monde!');

    // Verify the main agent tracked the tool call in its steps
    $runtimeConfig = $mainAgent->getRuntimeConfig();
    $steps = $runtimeConfig->context->getSteps();
    expect($steps)->toHaveCount(2, 'Main agent should have 2 steps (tool call + final response)');

    $step1 = $steps[0];
    expect($step1->hasToolCalls())->toBeTrue('Step 1 should have tool calls')
        ->and($step1->toolCalls[0]->function->name)->toBe('translate');

    // Check custom schema capability
    $translatorTool = $translatorAgent->asTool(
        name: 'translate',
        description: 'Translate text to another language.',
        schema: Schema::object()
            ->properties(
                Schema::string('target_language')->required(),
                Schema::string('text')->required(),
            ),
    );

    $schema = $translatorTool->schema()->toArray();

    expect($schema)->toBe([
        'type' => 'object',
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'properties' => [
            'target_language' => [
                'type' => 'string',
            ],
            'text' => [
                'type' => 'string',
            ],
        ],
        'required' => ['target_language', 'text'],
    ]);
});

test('it emits error chunk with exception when exception is thrown during streaming', function (): void {
    // Create a tool that throws an exception (named 'multiply' to match the fixture)
    $failingTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y): never {
            throw new RuntimeException('Tool execution failed');
        },
    );

    $llm = OpenAIChat::fake([
        // First response: LLM decides to call the tool (streaming with tool calls)
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream-tool-calls.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        id: 'TestAgent',
        prompt: 'You are a helpful assistant. Use the multiply tool when asked.',
        llm: $llm,
        tools: [$failingTool],
    );

    $result = $agent->stream(input: [
        'query' => 'What is 3 times 4?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Collect all chunks and look for error chunk
    $chunks = [];
    $errorChunk = null;
    $exceptionThrown = false;

    try {
        foreach ($result as $chunk) {
            $chunks[] = $chunk;

            if ($chunk->type === ChunkType::Error) {
                $errorChunk = $chunk;
            }
        }
    } catch (RuntimeException $e) {
        $exceptionThrown = true;
        expect($e->getMessage())->toBe('Tool execution failed');
    }

    // The exception should be thrown (this is current behavior)
    // But we want to verify that an error chunk with the exception is also emitted
    expect($exceptionThrown)->toBeTrue('Exception should be thrown when tool fails');

    // Verify that an error chunk was emitted before the exception was thrown
    expect($errorChunk)->not->toBeNull('Error chunk should be emitted when exception occurs during streaming');

    if ($errorChunk !== null) {
        expect($errorChunk->type)->toBe(ChunkType::Error);
        expect($errorChunk->exception)->not->toBeNull('Error chunk should have the exception attached');
        expect($errorChunk->exception)->toBeInstanceOf(RuntimeException::class);
        expect($errorChunk->exception->getMessage())->toBe('Tool execution failed');
    }
});

test('it dispatches AgentStepError event when exception is thrown during streaming', function (): void {
    // Create a tool that throws an exception
    $failingTool = tool(
        'multiply',
        'Multiply two numbers together',
        function (int $x, int $y): never {
            throw new RuntimeException('Tool execution failed');
        },
    );

    $llm = OpenAIChat::fake([
        // First response: LLM decides to call the tool (streaming with tool calls)
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream-tool-calls.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $agent = new Agent(
        id: 'TestAgent',
        prompt: 'You are a helpful assistant. Use the multiply tool when asked.',
        llm: $llm,
        tools: [$failingTool],
    );

    $stepErrorCalled = false;
    $stepErrorEvent = null;

    $agent->onStepError(function (AgentStepError $event) use (&$stepErrorCalled, &$stepErrorEvent): void {
        $stepErrorCalled = true;
        $stepErrorEvent = $event;
    });

    $result = $agent->stream(input: [
        'query' => 'What is 3 times 4?',
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Collect chunks
    $exceptionThrown = false;

    try {
        foreach ($result as $chunk) {
            // Just consume the stream
        }
    } catch (RuntimeException $e) {
        $exceptionThrown = true;
        expect($e->getMessage())->toBe('Tool execution failed');
    }

    // The exception should be thrown
    expect($exceptionThrown)->toBeTrue('Exception should be thrown when tool fails');

    // Verify that the AgentStepError event was dispatched
    expect($stepErrorCalled)->toBeTrue('AgentStepError event should be dispatched when exception occurs during streaming');

    if ($stepErrorEvent !== null) {
        expect($stepErrorEvent->exception)->not->toBeNull('AgentStepError event should have the exception');
        expect($stepErrorEvent->exception)->toBeInstanceOf(RuntimeException::class);
        expect($stepErrorEvent->exception->getMessage())->toBe('Tool execution failed');
    }
});
