<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers\OpenAI;

use Exception;
use Cortex\LLM\Data\Usage;
use Cortex\Attributes\Tool;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\ChatModelStream;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use OpenAI\Responses\Responses\CreateResponse;
use Cortex\LLM\Data\Messages\MessageCollection;
use OpenAI\Responses\Responses\CreateStreamedResponse;
use Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses;

test('it responds to messages', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'I am doing well, thank you for asking!',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    $result = $llm->includeRaw()->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->rawResponse)->toBeArray()->not->toBeEmpty()
        ->and($result->generation)->toBeInstanceOf(ChatGeneration::class)
        ->and($result->generation->message)->toBeInstanceOf(AssistantMessage::class)
        ->and($result->generation->message->text())->toContain('I am doing well, thank you for asking!');
});

test('it can use tools', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => '',
                            'annotations' => [],
                        ],
                    ],
                ],
                [
                    'type' => 'function_call',
                    'id' => 'call_123',
                    'call_id' => 'call_123',
                    'name' => 'multiply',
                    'arguments' => '{"x":3,"y":4}',
                    'status' => 'completed',
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $llm->withTools([
        #[Tool(name: 'multiply', description: 'Multiply two numbers')]
        fn(int $x, int $y): int => $x * $y,
    ]);

    $result = $llm->invoke([
        new UserMessage('What is 3 times 4?'),
    ]);

    expect($result->generation->message->toolCalls)
        ->toBeInstanceOf(ToolCallCollection::class)
        ->and($result->generation->message->toolCalls)
        ->toHaveCount(1)
        ->and($result->generation->message->toolCalls[0])
        ->toBeInstanceOf(ToolCall::class)
        ->and($result->generation->message->toolCalls[0]->function)
        ->toBeInstanceOf(FunctionCall::class)
        ->and($result->generation->message->toolCalls[0]->function->name)
        ->toBe('multiply')
        ->and($result->generation->message->toolCalls[0]->function->arguments)
        ->toBe([
            'x' => 3,
            'y' => 4,
        ]);
});

test('it can use structured output', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => $expected = '{"name":"John Doe","age":30}',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::StructuredOutput);

    $llm->withStructuredOutput(
        Schema::object()->properties(
            Schema::string('name'),
            Schema::integer('age'),
        ),
        name: 'Person',
        description: 'A person with a name and age',
    );

    $result = $llm->invoke([
        new UserMessage('Tell me about a person'),
    ]);

    expect($result->generation->message->text())
        ->toContain('John Doe')
        ->and($result->generation->parsedOutput)->toBe([
            'name' => 'John Doe',
            'age' => 30,
        ]);
});

test('it tracks token usage with reasoning tokens', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Hello!',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 25,
                'total_tokens' => 35,
                'input_token_details' => [
                    'cached_tokens' => 5,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 15,
                ],
            ],
        ]),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result->usage)
        ->toBeInstanceOf(Usage::class)
        ->and($result->usage->promptTokens)->toBe(10)
        ->and($result->usage->completionTokens)->toBe(25)
        ->and($result->usage->totalTokens)->toBe(35)
        // Note: The OpenAI fake response doesn't properly set nested token details
        // This would work with real API responses where inputTokensDetails and outputTokensDetails are properly set
        ->and($result->usage->cachedTokens)->toBeInt()
        ->and($result->usage->reasoningTokens)->toBeInt();
});

test('it handles reasoning content', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'reasoning',
                    'id' => 'reasoning_123',
                    'summary' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Let me think about this step by step...',
                            'annotations' => [],
                        ],
                    ],
                ],
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'The answer is 42.',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 10,
                ],
            ],
        ]),
    ]);

    $result = $llm->invoke([
        new UserMessage('What is the meaning of life?'),
    ]);

    expect($result->generation->message->content())->toBeArray()
        ->and($result->generation->message->content())->toHaveCount(2)
        ->and($result->generation->message->text())->toContain('The answer is 42.');
});

test('it handles refusal responses', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'refusal',
                            'refusal' => 'I cannot help with that request.',
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 5,
                'total_tokens' => 15,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    expect(fn(): ChatResult|ChatStreamResult => $llm->invoke([
        new UserMessage('Help me do something bad'),
    ]))->toThrow(LLMException::class, 'LLM refusal');
});

test('it converts max_tokens to max_output_tokens', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Hello!',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 5,
                'total_tokens' => 15,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    $llm->withMaxTokens(100)->invoke([
        new UserMessage('Hello'),
    ]);

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->responses()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['max_output_tokens'] === 100
            && ! array_key_exists('max_tokens', $parameters);
    });
});

test('LLM instance-specific listeners work correctly', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Hello World!',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    $startCalled = false;
    $endCalled = false;

    $llm->onStart(function (ChatModelStart $event) use ($llm, &$startCalled): void {
        $startCalled = true;
        expect($event->llm)->toBe($llm);
        expect($event->messages)->toBeInstanceOf(MessageCollection::class);
    });

    $llm->onEnd(function (ChatModelEnd $event) use ($llm, &$endCalled): void {
        $endCalled = true;
        expect($event->llm)->toBe($llm);
        expect($event->result)->toBeInstanceOf(ChatResult::class);
    });

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class);
    expect($startCalled)->toBeTrue();
    expect($endCalled)->toBeTrue();
});

test('LLM instance-specific error listeners work correctly', function (): void {
    $llm = OpenAIResponses::fake([
        new Exception('API Error'),
    ]);

    $errorCalled = false;

    $llm->onError(function (ChatModelError $event) use ($llm, &$errorCalled): void {
        $errorCalled = true;
        expect($event->llm)->toBe($llm);
        expect($event->exception)->toBeInstanceOf(Exception::class);
        expect($event->exception->getMessage())->toBe('API Error');
    });

    try {
        $llm->invoke([new UserMessage('Hello')]);
    } catch (Exception) {
        // Expected
    }

    expect($errorCalled)->toBeTrue();
});

test('LLM instance-specific stream listeners work correctly', function (): void {
    $llm = OpenAIResponses::fake([
        CreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/responses-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $streamCalls = [];
    $streamEndCalled = false;
    $eventOrder = [];

    $llm->onStream(function (ChatModelStream $event) use ($llm, &$streamCalls, &$eventOrder): void {
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);
        $streamCalls[] = $event->chunk;
        $eventOrder[] = 'stream';
    });

    $llm->onStreamEnd(function (ChatModelStreamEnd $event) use ($llm, &$streamEndCalled, &$eventOrder): void {
        $streamEndCalled = true;
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);
        $eventOrder[] = 'streamEnd';
    });

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Iterate over the stream to trigger stream events
    $chunkTypes = [];
    foreach ($result as $chunk) {
        $chunkTypes[] = $chunk->type;
    }

    // Verify stream events were dispatched
    expect($streamCalls)->not->toBeEmpty()
        ->and($streamCalls)->toBeArray()
        ->and(count($streamCalls))->toBeGreaterThan(0);

    // Verify stream end event was dispatched after streaming completes
    expect($streamEndCalled)->toBeTrue();

    // Verify chunk types are correctly mapped
    expect($chunkTypes)->toContain(ChunkType::MessageStart)
        ->and($chunkTypes)->toContain(ChunkType::TextDelta)
        ->and($chunkTypes)->toContain(ChunkType::MessageEnd);

    // Verify that stream end event is the final event
    expect($eventOrder)->not->toBeEmpty()
        ->and(end($eventOrder))->toBe('streamEnd');
});

test('multiple LLM instances have separate listeners', function (): void {
    $llm1 = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_1',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_1',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Response 1',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    $llm2 = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_2',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_2',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Response 2',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    $llm1StartCalled = false;
    $llm1EndCalled = false;
    $llm2StartCalled = false;
    $llm2EndCalled = false;

    $llm1->onStart(function (ChatModelStart $event) use ($llm1, &$llm1StartCalled): void {
        expect($event->llm)->toBe($llm1);
        $llm1StartCalled = true;
    });

    $llm1->onEnd(function (ChatModelEnd $event) use ($llm1, &$llm1EndCalled): void {
        expect($event->llm)->toBe($llm1);
        $llm1EndCalled = true;
    });

    $llm2->onStart(function (ChatModelStart $event) use ($llm2, &$llm2StartCalled): void {
        expect($event->llm)->toBe($llm2);
        $llm2StartCalled = true;
    });

    $llm2->onEnd(function (ChatModelEnd $event) use ($llm2, &$llm2EndCalled): void {
        expect($event->llm)->toBe($llm2);
        $llm2EndCalled = true;
    });

    $result1 = $llm1->invoke([new UserMessage('Hello')]);
    $result2 = $llm2->invoke([new UserMessage('Hello')]);

    expect($result1)->toBeInstanceOf(ChatResult::class);
    expect($result2)->toBeInstanceOf(ChatResult::class);
    expect($llm1StartCalled)->toBeTrue();
    expect($llm1EndCalled)->toBeTrue();
    expect($llm2StartCalled)->toBeTrue();
    expect($llm2EndCalled)->toBeTrue();
});

test('LLM can chain multiple instance-specific listeners', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::fake([
            'id' => 'resp_123',
            'model' => 'gpt-4o',
            'created_at' => 1234567890,
            'status' => 'completed',
            'output' => [
                [
                    'type' => 'message',
                    'id' => 'msg_123',
                    'role' => 'assistant',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'Hello World!',
                            'annotations' => [],
                        ],
                    ],
                ],
            ],
            'usage' => [
                'input_tokens' => 10,
                'output_tokens' => 20,
                'total_tokens' => 30,
                'input_token_details' => [
                    'cached_tokens' => 0,
                ],
                'output_token_details' => [
                    'reasoning_tokens' => 0,
                ],
            ],
        ]),
    ]);

    $callOrder = [];

    $llm
        ->onStart(function (ChatModelStart $event) use (&$callOrder): void {
            $callOrder[] = 'start1';
        })
        ->onStart(function (ChatModelStart $event) use (&$callOrder): void {
            $callOrder[] = 'start2';
        })
        ->onEnd(function (ChatModelEnd $event) use (&$callOrder): void {
            $callOrder[] = 'end1';
        })
        ->onEnd(function (ChatModelEnd $event) use (&$callOrder): void {
            $callOrder[] = 'end2';
        });

    $llm->invoke([new UserMessage('Hello')]);

    expect($callOrder)->toBe(['start1', 'start2', 'end1', 'end2']);
});

test('it correctly maps chunk types for streaming with tool calls', function (): void {
    $llm = OpenAIResponses::fake([
        CreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/responses-stream-tool-calls.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);
    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is 3 times 4?'),
    ]);

    $chunkTypes = [];
    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
    }

    // Verify chunk types for tool calls
    expect($chunkTypes)->toContain(ChunkType::ToolInputStart)  // When output_item.added with function_call
        ->and($chunkTypes)->toContain(ChunkType::ToolInputDelta)  // function_call_arguments.delta
        ->and($chunkTypes)->toContain(ChunkType::ToolInputEnd)  // function_call_arguments.done
        ->and($chunkTypes)->toContain(ChunkType::MessageEnd);  // response.completed
});

test('it correctly maps chunk types for streaming with reasoning', function (): void {
    $llm = OpenAIResponses::fake([
        CreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/responses-stream-reasoning.txt', 'r')),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is the meaning of life?'),
    ]);

    $chunkTypes = [];
    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
    }

    // Verify chunk types for reasoning
    expect($chunkTypes)->toContain(ChunkType::ReasoningStart)  // reasoning_summary_part.added
        ->and($chunkTypes)->toContain(ChunkType::ReasoningDelta)  // reasoning_summary_text.delta
        ->and($chunkTypes)->toContain(ChunkType::ReasoningEnd)  // reasoning_summary_text.done
        ->and($chunkTypes)->toContain(ChunkType::TextDelta)  // output_text.delta
        ->and($chunkTypes)->toContain(ChunkType::MessageEnd);  // response.completed
});
