<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers\Anthropic;

use Cortex\Cortex;
use Cortex\LLM\Data\Usage;
use Cortex\Attributes\Tool;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\Tasks\Enums\StructuredOutputMode;
use Anthropic\Responses\Meta\MetaInformation;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Anthropic\Responses\Messages\CreateResponse as ChatCreateResponse;
use Anthropic\Responses\Messages\CreateStreamedResponse as ChatCreateStreamedResponse;

test('it responds to messages', function (): void {
    $llm = AnthropicChat::fake([
        ChatCreateResponse::fake([
            'content' => [
                [
                    'type' => 'text',
                    'text' => 'I am doing well, thank you for asking!',
                ],
            ],
        ]),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->rawResponse)
        ->toBeArray()->not->toBeEmpty()
        ->and($result->generation)
        ->toBeInstanceOf(ChatGeneration::class)
        ->and($result->generation->message)
        ->toBeInstanceOf(AssistantMessage::class)
        ->and($result->generation->message->content)
        ->toBeArray()
        ->toContainOnlyInstancesOf(TextContent::class)
        ->and($result->generation->message->content[0]->text)
        ->toBe('I am doing well, thank you for asking!');
});

test('it can stream', function (): void {
    $llm = AnthropicChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/anthropic/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $output = $chunks->reduce(function (string $carry, ChatGenerationChunk $chunk) {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class);

        return $carry . ($chunk->message->content ?? '');
    }, '');

    expect($output)->toBe('Hello!');
});

test('it can use tools', function (): void {
    $llm = AnthropicChat::fake([
        createAnthropicResponse([
            'content' => [
                [
                    'type' => 'tool_use',
                    'id' => 'call_123',
                    'name' => 'multiply',
                    'input' => [
                        'x' => 3,
                        'y' => 4,
                    ],
                ],
            ],
        ]),
    ]);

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
    $response = createAnthropicResponse([
        'stop_reason' => 'end_turn',
        'content' => [
            [
                'type' => 'text',
                'text' => '{"name":"John Doe","age":30}',
            ],
        ],
    ]);

    $llm = AnthropicChat::fake([
        $response,
    ], 'claude-3-5-sonnet-20241022');

    $llm->addFeature(ModelFeature::StructuredOutput);

    $llm->withStructuredOutput(
        SchemaFactory::object()->properties(
            SchemaFactory::string('name'),
            SchemaFactory::integer('age'),
        ),
        name: 'Person',
        description: 'A person with a name and age',
    );

    $result = $llm->invoke([
        new UserMessage('Tell me about a person'),
    ]);

    expect($result->generation->message->content)
        ->toBeArray()
        ->toContainOnlyInstancesOf(TextContent::class)
        ->and($result->generation->message->content[0]->text)
        ->toBe('{"name":"John Doe","age":30}');

    expect($result->generation->parsedOutput)->toBe([
        'name' => 'John Doe',
        'age' => 30,
    ]);
});

test('it can use structured output using the schema tool', function (): void {
    $response = createAnthropicResponse([
        'stop_reason' => 'tool_use',
        'content' => [
            [
                'type' => 'tool_use',
                'id' => 'call_123',
                'name' => 'Person',
                'input' => [
                    'name' => 'John Doe',
                    'age' => 30,
                ],
            ],
        ],
    ]);

    $llm = AnthropicChat::fake([
        $response,
    ], 'claude-3-5-sonnet-20241022');

    $llm->addFeature(ModelFeature::ToolCalling);

    $schema = SchemaFactory::object('Person')->properties(
        SchemaFactory::string('name'),
        SchemaFactory::integer('age'),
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

    /** @var \Anthropic\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->messages()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['model'] === 'claude-3-5-sonnet-20241022'
            && $parameters['messages'][0]['role'] === 'user'
            && $parameters['messages'][0]['content'] === 'Tell me about a person'
            && $parameters['tools'][0]['type'] === 'custom'
            && $parameters['tools'][0]['name'] === 'Person'
            && $parameters['tools'][0]['input_schema']['properties']['name']['type'] === 'string'
            && $parameters['tools'][0]['input_schema']['properties']['age']['type'] === 'integer';
    });
});

test('it can stream with structured output', function (): void {
    $llm = AnthropicChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/anthropic/chat-stream-json.txt', 'r')),
    ], 'claude-3-5-sonnet-20241022');

    $llm->addFeature(ModelFeature::StructuredOutput);
    $llm->withStreaming();

    class AnthropicJoke
    {
        public function __construct(
            public ?string $setup = null,
            public ?string $punchline = null,
        ) {}
    }

    $result = $llm->withStructuredOutput(AnthropicJoke::class)->invoke([
        new UserMessage('Tell me a joke about dogs'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    $hasValidParsedOutput = false;

    $result->each(function (ChatGenerationChunk $chunk) use (&$hasValidParsedOutput): void {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class);

        // Check if this chunk has the parsed output we expect
        if ($chunk->isFinal) {
            expect($chunk->parsedOutput->setup)->toBe('Why did the dog sit in the shade?')
                ->and($chunk->parsedOutput->punchline)->toBe("Because he didn't want to be a hot dog!");

            $hasValidParsedOutput = true;
        }
    });

    expect($hasValidParsedOutput)->toBeTrue('Expected at least one chunk to have valid parsed output');

    /** @var \Anthropic\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->messages()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['model'] === 'claude-3-5-sonnet-20241022'
            && $parameters['messages'][0]['role'] === 'user'
            && $parameters['messages'][0]['content'] === 'Tell me a joke about dogs';
    });
});

test('it can stream with tool calls', function (): void {
    $llm = AnthropicChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../../fixtures/anthropic/chat-stream-tool-calls.txt', 'r')),
    ], 'claude-3-5-sonnet-20241022');

    $llm->addFeature(ModelFeature::ToolCalling);
    $llm->withStreaming();

    $llm->withTools([
        #[Tool(name: 'multiply', description: 'Multiply two numbers')]
        fn(int $x, int $y): int => $x * $y,
    ]);

    $result = $llm->invoke([
        new UserMessage('What is 3 times 4?'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    $hasToolCalls = false;
    $toolCallsAccumulated = false;

    $result->each(function (ChatGenerationChunk $chunk) use (&$hasToolCalls, &$toolCallsAccumulated): void {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class);

        // Check if we have tool calls in any chunk
        if ($chunk->message->toolCalls?->isNotEmpty()) {
            $hasToolCalls = true;

            // Check if tool calls are properly accumulated
            if ($chunk->isFinal) {
                expect($chunk->message->toolCalls)
                    ->toBeInstanceOf(ToolCallCollection::class)
                    ->and($chunk->message->toolCalls)
                    ->toHaveCount(1)
                    ->and($chunk->message->toolCalls[0])
                    ->toBeInstanceOf(ToolCall::class)
                    ->and($chunk->message->toolCalls[0]->id)
                    ->toBe('call_multiply_123')
                    ->and($chunk->message->toolCalls[0]->function)
                    ->toBeInstanceOf(FunctionCall::class)
                    ->and($chunk->message->toolCalls[0]->function->name)
                    ->toBe('multiply')
                    ->and($chunk->message->toolCalls[0]->function->arguments)
                    ->toBe([
                        'x' => 3,
                        'y' => 4,
                    ]);

                $toolCallsAccumulated = true;
            }
        }
    });

    expect($hasToolCalls)->toBeTrue('Expected at least one chunk to have tool calls')
        ->and($toolCallsAccumulated)->toBeTrue('Expected final chunk to have complete tool call data');

    /** @var \Anthropic\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->messages()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['model'] === 'claude-3-5-sonnet-20241022'
            && $parameters['messages'][0]['role'] === 'user'
            && $parameters['messages'][0]['content'] === 'What is 3 times 4?'
            && $parameters['tools'][0]['type'] === 'custom'
            && $parameters['tools'][0]['name'] === 'multiply';
    });
});

test('it can use structured output with an enum', function (): void {
    $llm = AnthropicChat::fake([
        createAnthropicResponse([
            'content' => [
                [
                    'type' => 'text',
                    'text' => '{"AnthropicSentiment":"positive"}',
                ],
            ],
        ]),
        createAnthropicResponse([
            'content' => [
                [
                    'type' => 'text',
                    'text' => '{"AnthropicSentiment":"neutral"}',
                ],
            ],
        ]),
        createAnthropicResponse([
            'content' => [
                [
                    'type' => 'text',
                    'text' => '{"AnthropicSentiment":"negative"}',
                ],
            ],
        ]),
        createAnthropicResponse([
            'content' => [
                [
                    'type' => 'text',
                    'text' => '{"AnthropicSentiment":"neutral"}',
                ],
            ],
        ]),
    ], 'claude-3-5-sonnet-20241022');

    $llm->addFeature(ModelFeature::StructuredOutput);

    enum AnthropicSentiment: string
    {
        case Positive = 'positive';
        case Negative = 'negative';
        case Neutral = 'neutral';
    }

    $llm->withStructuredOutput(AnthropicSentiment::class);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is awesome')->parsedOutput)
        ->toBe(AnthropicSentiment::Positive);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is okay')->parsedOutput)
        ->toBe(AnthropicSentiment::Neutral);

    expect($llm->invoke('Analyze the sentiment of this text: This pizza is terrible')->parsedOutput)
        ->toBe(AnthropicSentiment::Negative);

    $getSentiment = Cortex::prompt('Analyze the sentiment of this text: {input}')->llm($llm);

    $result = $getSentiment->invoke('This pizza is average');

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->parsedOutput)->toBe(AnthropicSentiment::Neutral);
});

test('it can force json output', function (): void {
    $response = createAnthropicResponse([
        'content' => [
            [
                'type' => 'text',
                'text' => '{"setup":"Why did the scarecrow win an award?","punchline":"Because he was outstanding in his field!"}',
            ],
        ],
    ]);

    $llm = AnthropicChat::fake([
        $response,
    ], 'claude-3-5-sonnet-20241022');

    $llm->addFeature(ModelFeature::JsonOutput);
    $llm->forceJsonOutput();

    $result = $llm->invoke([
        new UserMessage('Tell me a joke'),
    ]);

    expect($result->generation->message->content)
        ->toBeArray()
        ->toContainOnlyInstancesOf(TextContent::class)
        ->and($result->generation->message->content[0]->text)
        ->toBe('{"setup":"Why did the scarecrow win an award?","punchline":"Because he was outstanding in his field!"}');
});

test('it can set temperature and max tokens', function (): void {
    $llm = AnthropicChat::fake([
        createAnthropicResponse([
            'content' => [
                [
                    'type' => 'text',
                    'text' => 'Hello!',
                ],
            ],
        ]),
    ]);

    $llm->withTemperature(0.7)->withMaxTokens(100)->invoke([
        new UserMessage('Hello'),
    ]);

    /** @var \Anthropic\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->messages()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['temperature'] === 0.7 && $parameters['max_tokens'] === 100;
    });
});

test('it tracks token usage', function (): void {
    $response = createAnthropicResponse([
        'usage' => [
            'input_tokens' => 10,
            'output_tokens' => 20,
        ],
        'content' => [
            [
                'type' => 'text',
                'text' => 'Hello!',
            ],
        ],
    ]);

    $llm = AnthropicChat::fake([
        $response,
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result->usage)
        ->toBeInstanceOf(Usage::class)
        ->and($result->usage->promptTokens)->toBe(10)
        ->and($result->usage->completionTokens)->toBe(20);
});

// Helper function to create Anthropic responses without fake() merging issues
function createAnthropicResponse(array $attributes): ChatCreateResponse
{
    $defaults = [
        'id' => 'msg_test_' . uniqid(),
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-3-5-sonnet-20241022',
        'stop_sequence' => null,
        'stop_reason' => 'end_turn',
        'usage' => [
            'input_tokens' => 10,
            'output_tokens' => 20,
        ],
    ];

    return ChatCreateResponse::from(
        array_merge($defaults, $attributes),
        MetaInformation::from([]),
    );
}
