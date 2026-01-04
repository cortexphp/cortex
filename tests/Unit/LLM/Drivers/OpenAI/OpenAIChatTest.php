<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers\OpenAI;

use Exception;
use Cortex\Cortex;
use Cortex\LLM\Data\Usage;
use Cortex\Attributes\Tool;
use Cortex\Tools\SchemaTool;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\ChatModelStream;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;
use OpenAI\Responses\Chat\CreateStreamedResponse as ChatCreateStreamedResponse;

test('it responds to messages', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'I am doing well, thank you for asking!',
                    ],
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
        ->and($result->generation->message->text())->toBe('I am doing well, thank you for asking!');
});

test('it can stream', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    $expectedOutput = 'Hello! I’m just a program, so I don’t have feelings, but I’m here and ready to help you with whatever you need. How can I assist you today?';

    $chunkTypes = [];
    $allChunks = [];
    $output = $chunks->reduce(function (string $carry, ChatGenerationChunk $chunk) use (&$chunkTypes, &$allChunks, $expectedOutput) {
        $chunkTypes[] = $chunk->type;
        $allChunks[] = $chunk;

        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class)
            ->and($chunk->contentSoFar)->toBeArray()
            ->and($expectedOutput)->toContain($chunk->message->content);

        // Verify contentSoFar contains TextContent objects
        foreach ($chunk->contentSoFar as $content) {
            expect($content)->toBeInstanceOf(TextContent::class);
        }

        return $carry . $chunk->message->content;
    }, '');

    expect($output)->toBe($expectedOutput);

    // Verify chunk types are correctly mapped
    expect($chunkTypes)->toHaveCount(39)
        ->and($chunkTypes[0])->toBe(ChunkType::TextStart)   // First text content
        ->and($chunkTypes[1])->toBe(ChunkType::TextDelta)   // Subsequent text
        ->and($chunkTypes[37])->toBe(ChunkType::TextDelta)   // Last text content
        ->and($chunkTypes[38])->toBe(ChunkType::TextEnd);
    $finalChunk = array_find($allChunks, fn($chunk) => $chunk->isFinal);

    expect($finalChunk)->not->toBeNull()
        ->and($finalChunk->contentSoFar)->toBeArray()
        ->and($finalChunk->contentSoFar)->toHaveCount(1)
        ->and($finalChunk->contentSoFar[0])->toBeInstanceOf(TextContent::class)
        ->and($finalChunk->contentSoFar[0]->text)->toBe($expectedOutput);
});

test('it tracks contentSoFar incrementally during streaming', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    $contentSoFarLengths = [];
    $hasPartialContent = false;

    foreach ($chunks as $chunk) {
        expect($chunk->contentSoFar)->toBeArray();

        $contentSoFarLengths[] = count($chunk->contentSoFar);

        // During streaming, contentSoFar should include partial content being built
        if ($chunk->contentSoFar !== []) {
            $hasPartialContent = true;
            // Verify the last item is a TextContent object
            $contentArray = $chunk->contentSoFar;
            $lastContent = $contentArray[count($contentArray) - 1];
            expect($lastContent instanceof TextContent)->toBeTrue();
        }
    }

    // Verify that contentSoFar grows during streaming
    expect($hasPartialContent)->toBeTrue('Expected contentSoFar to include partial content during streaming')
        ->and($contentSoFarLengths)->toContain(1) // Should have at least one content item at some point
        ->and(max($contentSoFarLengths))->toBeGreaterThanOrEqual(1); // Should reach at least 1 item
});

test('it can use tools', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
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
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => $expected = '{"name":"John Doe","age":30}',
                    ],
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
        ->toBe($expected)
        ->and($result->generation->message->content())
        ->toBe($expected);

    expect($result->generation->parsedOutput)->toBe([
        'name' => 'John Doe',
        'age' => 30,
    ]);
});

test('it can use structured output using the schema tool', function (): void {
    $llm = OpenAIChat::fake([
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
                                    'name' => SchemaTool::NAME,
                                    'arguments' => '{"name":"John Doe","age":30}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $schema = Schema::object('Person')->properties(
        Schema::string('name'),
        Schema::integer('age'),
    );

    $llm->withStructuredOutput($schema, outputMode: StructuredOutputMode::Tool);

    $result = $llm->invoke([
        new UserMessage('Tell me about a person'),
    ]);

    expect($result->parsedOutput)
        ->toBe([
            'name' => 'John Doe',
            'age' => 30,
        ]);

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['model'] === 'gpt-4o'
            && $parameters['messages'][0]['role'] === 'user'
            && $parameters['messages'][0]['content'] === 'Tell me about a person'
            && $parameters['tools'][0]['type'] === 'function'
            && $parameters['tools'][0]['function']['name'] === SchemaTool::NAME
            && $parameters['tools'][0]['function']['parameters']['properties']['name']['type'] === 'string'
            && $parameters['tools'][0]['function']['parameters']['properties']['age']['type'] === 'integer';
    });
});

test('it can stream with structured output', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream-json.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::StructuredOutput);

    $llm->withStreaming();

    class Joke
    {
        public function __construct(
            public ?string $setup = null,
            public ?string $punchline = null,
        ) {}
    }

    $result = $llm->withStructuredOutput(Joke::class)->invoke([
        new UserMessage('Tell me a joke about dogs'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    $finalCalled = false;

    $result->each(function (ChatGenerationChunk $chunk) use (&$finalCalled): void {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class);

        if ($chunk->isFinal) {
            expect($chunk->parsedOutput)->toBeInstanceOf(Joke::class)
                ->and($chunk->parsedOutput->setup)->toBe('Why did the dog sit in the shade?')
                ->and($chunk->parsedOutput->punchline)->toBe("Because it didn't want to be a hot dog!");

            $finalCalled = true;
        }
    });

    expect($finalCalled)->toBeTrue();

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['model'] === 'gpt-4o'
            && $parameters['messages'][0]['role'] === 'user'
            && $parameters['messages'][0]['content'] === 'Tell me a joke about dogs';
    });
});

test('it can use structured output with an enum', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"Sentiment":"positive"}',
                    ],
                ],
            ],
        ]),
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"Sentiment":"neutral"}',
                    ],
                ],
            ],
        ]),
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"Sentiment":"negative"}',
                    ],
                ],
            ],
        ]),
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"Sentiment":"neutral"}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::StructuredOutput);

    enum Sentiment: string
    {
        case Positive = 'positive';
        case Negative = 'negative';
        case Neutral = 'neutral';
    }

    $llm->withStructuredOutput(Sentiment::class);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is awesome')->content())
        ->toBe(Sentiment::Positive)
        ->and($llm->invoke('Analyze the sentiment of this text: This pizza is okay')->content())
        ->toBe(Sentiment::Neutral)
        ->and($llm->invoke('Analyze the sentiment of this text: This pizza is terrible')->content())
        ->toBe(Sentiment::Negative);

    $getSentiment = Cortex::prompt('Analyze the sentiment of this text: {input}')->llm($llm);

    $result = $getSentiment->invoke('This pizza is average');

    expect($result)
        ->toBeInstanceOf(ChatResult::class)
        ->and($result->parsedOutput)->toBe(Sentiment::Neutral);
});

test('it can force json output', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => $expected = '{"setup":"Why did the scarecrow win an award?","punchline":"Because he was outstanding in his field!"}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::JsonOutput);

    $llm->forceJsonOutput();

    $result = $llm->invoke([
        new UserMessage('Tell me a joke'),
    ]);

    expect($result->generation->message->text())
        ->toBe($expected)
        ->and($result->generation->message->content())
        ->toBe($expected);
});

test('it can set temperature and max tokens', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake(),
    ]);

    $llm->withTemperature(0.7)->withMaxTokens(100)->invoke([
        new UserMessage('Hello'),
    ]);

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['temperature'] === 0.7 && $parameters['max_completion_tokens'] === 100;
    });
});

test('it tracks token usage', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 20,
                'total_tokens' => 30,
            ],
        ]),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result->usage)
        ->toBeInstanceOf(Usage::class)
        ->and($result->usage->promptTokens)->toBe(10)
        ->and($result->usage->completionTokens)->toBe(20)
        ->and($result->usage->totalTokens)->toBe(30);
});

test('it correctly maps chunk types for streaming', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    $chunksData = [];
    $chunks->each(function (ChatGenerationChunk $chunk) use (&$chunksData): void {
        $chunksData[] = $chunk;
    });

    // Verify the expected chunk type sequence
    expect($chunksData)->toHaveCount(39)
        ->and($chunksData[0]->type)->toBe(ChunkType::TextStart)
        ->and($chunksData[1]->type)->toBe(ChunkType::TextDelta)
        ->and($chunksData[37]->type)->toBe(ChunkType::TextDelta)
        ->and($chunksData[38]->type)->toBe(ChunkType::TextEnd);
});

test('it correctly maps chunk types for tool calls streaming', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream-tool-calls.txt', 'r')),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $llm->withTools([
        #[Tool(name: 'multiply', description: 'Multiply two numbers')]
        fn(int $x, int $y): int => $x * $y,
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is 3 times 4?'),
    ]);

    $chunksData = [];
    $finalChunk = null;

    $chunks->each(function (ChatGenerationChunk $chunk) use (&$chunksData, &$finalChunk): void {
        $chunksData[] = $chunk;

        if ($chunk->isFinal) {
            $finalChunk = $chunk;
        }
    });

    // Verify the expected chunk type sequence for tool calls
    expect($chunksData)->toHaveCount(12)
        ->and($chunksData[0]->type)->toBe(ChunkType::ToolInputStart)
        ->and($chunksData[1]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[2]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[3]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[4]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[5]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[6]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[7]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[8]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[9]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[10]->type)->toBe(ChunkType::ToolInputDelta)
        ->and($chunksData[11]->type)->toBe(ChunkType::ToolInputEnd);

    // // Verify the final chunk has tool calls
    expect($finalChunk)->not->toBeNull();
    expect($finalChunk?->message->toolCalls)->not->toBeNull()
        ->toHaveCount(1);
    expect($finalChunk?->message->toolCalls?->first()->function->name)->toBe('multiply');
    expect($finalChunk?->message->toolCalls?->first()->function->arguments)->toBe([
        'x' => 3,
        'y' => 4,
    ]);
});

test('LLM instance-specific listeners work correctly', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello World!',
                    ],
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
    $llm = OpenAIChat::fake([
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
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $streamCalls = [];

    $llm->onStream(function (ChatModelStream $event) use ($llm, &$streamCalls): void {
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);
        $streamCalls[] = $event->chunk;
    });

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Iterate over the stream to trigger stream events
    foreach ($result as $chunk) {
        // Events are dispatched during iteration
    }

    expect($streamCalls)->not->toBeEmpty();
});

test('LLM instance-specific stream and stream end listeners work correctly', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/openai/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $streamCalls = [];
    $streamEndCalled = false;
    $streamEndChunk = null;
    $eventOrder = [];

    $llm->onStream(function (ChatModelStream $event) use ($llm, &$streamCalls, &$eventOrder): void {
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);
        $streamCalls[] = $event->chunk;
        $eventOrder[] = 'stream';
    });

    $llm->onStreamEnd(function (ChatModelStreamEnd $event) use ($llm, &$streamEndCalled, &$streamEndChunk, &$eventOrder): void {
        $streamEndCalled = true;
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);

        $streamEndChunk = $event->chunk;
        $eventOrder[] = 'streamEnd';
    });

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Iterate over the stream to trigger stream events
    foreach ($result as $chunk) {
        // Events are dispatched during iteration
    }

    // Verify stream events were dispatched
    expect($streamCalls)->not->toBeEmpty()
        ->and($streamCalls)->toBeArray()
        ->and(count($streamCalls))->toBeGreaterThan(0);

    // Verify stream end event was dispatched after streaming completes
    expect($streamEndCalled)->toBeTrue()
        ->and($streamEndChunk)->not->toBeNull()
        ->and($streamEndChunk)->toBeInstanceOf(ChatGenerationChunk::class);

    // Verify that stream end event is the final event (after all stream events)
    expect($eventOrder)->not->toBeEmpty()
        ->and($eventOrder)->toContain('stream')
        ->and($eventOrder)->toContain('streamEnd')
        ->and($eventOrder[count($eventOrder) - 1])->toBe('streamEnd');

    // Verify all stream events occurred before the stream end event
    $streamEndIndex = array_search('streamEnd', $eventOrder, true);
    $streamEventsBeforeEnd = array_slice($eventOrder, 0, $streamEndIndex);
    expect($streamEventsBeforeEnd)->toHaveCount(count($streamCalls))
        ->and($streamEventsBeforeEnd)->toContain('stream')
        ->and($streamEventsBeforeEnd)->not->toContain('streamEnd');
});

test('multiple LLM instances have separate listeners', function (): void {
    $llm1 = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Response 1',
                    ],
                ],
            ],
        ]),
    ]);

    $llm2 = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Response 2',
                    ],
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
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello World!',
                    ],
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
