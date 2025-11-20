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
    $output = $chunks->reduce(function (string $carry, ChatGenerationChunk $chunk) use (&$chunkTypes, $expectedOutput) {
        $chunkTypes[] = $chunk->type;
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class)
            ->and($expectedOutput)->toContain($chunk->message->content);

        return $carry . $chunk->message->content;
    }, '');

    expect($output)->toBe($expectedOutput);

    // Verify chunk types are correctly mapped
    expect($chunkTypes)->toHaveCount(39)
        ->and($chunkTypes[0])->toBe(ChunkType::TextStart)   // First text content
        ->and($chunkTypes[1])->toBe(ChunkType::TextDelta)   // Subsequent text
        ->and($chunkTypes[36])->toBe(ChunkType::TextDelta)   // Last text content
        ->and($chunkTypes[37])->toBe(ChunkType::TextEnd);    // Text end in flush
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

    // $result = LLM::provider('ollama')
    //     ->withModel('mistral-small')
    //     ->withStructuredOutput(Sentiment::class)
    //     ->invoke([
    //         new SystemMessage('You are a helpful assistant that analyzes the sentiment of text.'),
    //         new UserMessage('Analyze this: This pizza is awful'),
    //     ]);

    // dd($result);

    $llm->withStructuredOutput(Sentiment::class);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is awesome')->parsedOutput)
        ->toBe(Sentiment::Positive);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is okay')->parsedOutput)
        ->toBe(Sentiment::Neutral);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is terrible')->parsedOutput)
        ->toBe(Sentiment::Negative);

    $getSentiment = Cortex::prompt('Analyze the sentiment of this text: {input}')->llm($llm);

    $result = $getSentiment->invoke('This pizza is average');

    expect($result)->toBeInstanceOf(ChatResult::class)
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

    $chunkTypes = [];
    $chunks->each(function (ChatGenerationChunk $chunk) use (&$chunkTypes): void {
        $chunkTypes[] = $chunk->type;
    });

    // Verify the expected chunk type sequence
    expect($chunkTypes)->toHaveCount(39)
        ->and($chunkTypes[1])->toBe(ChunkType::TextStart)   // First text content "I"
        ->and($chunkTypes[2])->toBe(ChunkType::TextDelta)   // " am"
        ->and($chunkTypes[3])->toBe(ChunkType::TextDelta)   // " doing"
        ->and($chunkTypes[4])->toBe(ChunkType::TextDelta)   // " well,"
        ->and($chunkTypes[5])->toBe(ChunkType::TextDelta)   // " thank"
        ->and($chunkTypes[6])->toBe(ChunkType::TextDelta)   // " you"
        ->and($chunkTypes[7])->toBe(ChunkType::TextDelta)   // " for"
        ->and($chunkTypes[8])->toBe(ChunkType::TextDelta)   // " asking"
        ->and($chunkTypes[9])->toBe(ChunkType::TextDelta)   // "!"
        ->and($chunkTypes[10])->toBe(ChunkType::TextEnd)    // Text end with finish_reason (isFinal=true)
        ->and($chunkTypes[11])->toBe(ChunkType::MessageEnd); // Message end in flush
})->todo();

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

    $chunkTypes = [];
    $finalChunk = null;

    $chunks->each(function (ChatGenerationChunk $chunk) use (&$chunkTypes, &$finalChunk): void {
        dump($chunk->toArray());
        $chunkTypes[] = $chunk->type;

        if ($chunk->isFinal) {
            $finalChunk = $chunk;
        }
    });

    dd(array_column($chunkTypes, 'value'));

    // Verify the expected chunk type sequence for tool calls
    // 1 ToolInputStart + 5 ToolInputDelta + 1 ToolInputEnd (JSON complete) + 1 empty delta with finish_reason
    // expect($chunkTypes)->toHaveCount(8)
    //     ->and($chunkTypes[0])->toBe(ChunkType::ToolInputStart)  // Tool call starts with ID and name
    //     ->and($chunkTypes[1])->toBe(ChunkType::ToolInputDelta)  // Arguments being streamed: {"x"
    //     ->and($chunkTypes[2])->toBe(ChunkType::ToolInputDelta)  // More arguments: :3
    //     ->and($chunkTypes[3])->toBe(ChunkType::ToolInputDelta)  // More arguments: ,
    //     ->and($chunkTypes[4])->toBe(ChunkType::ToolInputDelta)  // More arguments: "y"
    //     ->and($chunkTypes[5])->toBe(ChunkType::ToolInputDelta)  // More arguments: :4
    //     ->and($chunkTypes[6])->toBe(ChunkType::ToolInputEnd)    // Final arguments: } (JSON now complete and parseable)
    //     ->and($chunkTypes[7])->toBe(ChunkType::ToolInputDelta);  // Empty delta with finish_reason (isFinal=true)

    // // Verify the final chunk has tool calls
    // expect($finalChunk)->not->toBeNull();
    // expect($finalChunk?->message->toolCalls)->not->toBeNull()
    //     ->toHaveCount(1);
    // expect($finalChunk?->message->toolCalls?->first()->function->name)->toBe('multiply');
    // expect($finalChunk?->message->toolCalls?->first()->function->arguments)->toBe([
    //     'x' => 3,
    //     'y' => 4,
    // ]);
})->todo();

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
