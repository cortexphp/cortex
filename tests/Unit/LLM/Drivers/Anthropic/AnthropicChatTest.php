<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers\Anthropic;

use Cortex\Cortex;
use Cortex\LLM\Data\Usage;
use Cortex\Attributes\Tool;
use Cortex\Tools\SchemaTool;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Data\ChatGeneration;
use Saloon\Http\Faking\MockResponse;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\SDK\Anthropic\Requests\CreateMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Anthropic\Responses\Messages\CreateStreamedResponse as ChatCreateStreamedResponse;

test('it responds to messages', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $result = $llm->includeRaw()->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->rawResponse)->toBeArray()->not->toBeEmpty()
        ->and($result->generation)->toBeInstanceOf(ChatGeneration::class)
        ->and($result->generation->message)->toBeInstanceOf(AssistantMessage::class)
        ->and($result->generation->message->content)->toBeArray()->toContainOnlyInstancesOf(TextContent::class)
        ->and($result->generation->message->content[0]->text)->toBe("Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?");
});

test('it can stream', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->includeRaw()->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $allChunks = [];
    $output = $chunks->reduce(function (string $carry, ChatGenerationChunk $chunk) use (&$allChunks) {
        $allChunks[] = $chunk;

        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class)
            ->and($chunk->contentSoFar)->toBeArray();

        // Verify contentSoFar contains content objects
        foreach ($chunk->contentSoFar as $content) {
            expect($content instanceof TextContent || $content instanceof ReasoningContent)->toBeTrue();
        }

        return $carry . ($chunk->message->content ?? '');
    }, '');

    expect($output)->toBe("Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?");

    // Verify final chunk has complete content in contentSoFar
    $finalChunk = null;
    foreach ($allChunks as $chunk) {
        if ($chunk->isFinal) {
            /** @var \Cortex\LLM\Data\ChatGenerationChunk $finalChunk */
            $finalChunk = $chunk;
        }
    }

    // If still no chunks, something is wrong
    expect(count($allChunks))->toBeGreaterThan(0, 'Expected at least one chunk to be yielded')
        ->and($finalChunk)->not->toBeNull()
        ->and($finalChunk->contentSoFar)->toBeArray()
        ->and($finalChunk->contentSoFar)->toHaveCount(1)
        ->and($finalChunk->contentSoFar[0])->toBeInstanceOf(TextContent::class)
        ->and($finalChunk->contentSoFar[0]->text)->toBe("Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?");
});

test('it can stream with reasoning content', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/thinking-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->includeRaw()->stream([
        new UserMessage('What is the mass of the Moon?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $hasReasoningContent = false;
    $hasTextContent = false;
    $finalChunk = null;

    foreach ($chunks as $chunk) {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->contentSoFar)->toBeArray();

        // Verify contentSoFar contains content objects
        foreach ($chunk->contentSoFar as $content) {
            expect($content instanceof TextContent || $content instanceof ReasoningContent)->toBeTrue();

            if ($content instanceof ReasoningContent) {
                $hasReasoningContent = true;
                expect($content->id)->toBeString()
                    ->and($content->reasoning)->toBeString();
            }

            if ($content instanceof TextContent) {
                $hasTextContent = true;
            }
        }

        if ($chunk->isFinal) {
            $finalChunk = $chunk;
        }
    }

    expect($hasReasoningContent)->toBeTrue('Expected at least one chunk to have reasoning content')
        ->and($hasTextContent)->toBeTrue('Expected at least one chunk to have text content')
        ->and($finalChunk)->not->toBeNull()
        ->and($finalChunk->contentSoFar)->toBeArray()
        ->and($finalChunk->contentSoFar)->toHaveCount(2) // Should have both reasoning and text content
        ->and($finalChunk->contentSoFar[0])->toBeInstanceOf(ReasoningContent::class)
        ->and($finalChunk->contentSoFar[1])->toBeInstanceOf(TextContent::class);
});

test('it tracks contentSoFar incrementally during streaming', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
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
            // Verify the last item is a content object
            $contentArray = $chunk->contentSoFar;
            $lastContent = $contentArray[count($contentArray) - 1];
            expect($lastContent instanceof TextContent || $lastContent instanceof ReasoningContent)->toBeTrue();
        }
    }

    // Verify that contentSoFar grows during streaming
    expect($hasPartialContent)->toBeTrue('Expected contentSoFar to include partial content during streaming')
        ->and($contentSoFarLengths)->toContain(1) // Should have at least one content item at some point
        ->and(max($contentSoFarLengths))->toBeGreaterThanOrEqual(1); // Should reach at least 1 item
});

test('it can use tools', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use'),
    ]);

    $llm->addFeature(ModelFeature::ToolCalling);

    $llm->withTools([
        #[Tool(name: 'get_weather', description: 'Get the current weather in a given location')]
        fn(string $location): string => sprintf('The weather in %s is raining', $location),
    ]);

    $result = $llm->invoke([
        new UserMessage('What is the weather in Manchester?'),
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
        ->toBe('get_weather')
        ->and($result->generation->message->toolCalls[0]->function->arguments)
        ->toBe([
            'location' => 'Manchester, UK',
        ]);
});

test('it can use structured output', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output'),
    ]);

    $llm->addFeature(ModelFeature::StructuredOutput);
    $llm->withStructuredOutput(
        Schema::object()
            ->properties(
                Schema::string('name')->required(),
                Schema::string('email')->required(),
                Schema::string('plan_interest')->required(),
                Schema::boolean('demo_requested')->required(),
            )
            ->additionalProperties(false),
        name: 'Person',
        description: 'A person with a name and age',
    );

    $result = $llm->invoke([
        new UserMessage('Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.'),
    ]);

    expect($result->generation->message->content)
        ->toBeArray()
        ->toContainOnlyInstancesOf(TextContent::class)
        ->and($result->generation->message->content[0]->text)
        ->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}');

    expect($result->generation->parsedOutput)->toBe([
        'name' => 'John Smith',
        'email' => 'john@example.com',
        'plan_interest' => 'Enterprise',
        'demo_requested' => true,
    ]);
});

test('it can use structured output using the schema tool', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output-tool-use'),
    ]);

    $llm->addFeature(ModelFeature::ToolCalling);

    $schema = Schema::object('Person')->properties(
        Schema::string('name'),
        Schema::integer('age'),
    );

    $llm->withStructuredOutput($schema, outputMode: StructuredOutputMode::Tool);

    $result = $llm->withMaxTokens(1024)->invoke([
        new UserMessage('Tell me about a person'),
    ]);

    expect($result->parsedOutput)
        ->toBe([
            'name' => 'John Smith',
            'age' => 35,
        ]);

    expect($result->generation->message->content)
        ->toBeArray()
        ->toContainOnlyInstancesOf(TextContent::class);

    expect($result->generation->message->toolCalls)
        ->toBeInstanceOf(ToolCallCollection::class)
        ->and($result->generation->message->toolCalls)
        ->toHaveCount(1)
        ->and($result->generation->message->toolCalls[0])
        ->toBeInstanceOf(ToolCall::class)
        ->and($result->generation->message->toolCalls[0]->function)
        ->toBeInstanceOf(FunctionCall::class)
        ->and($result->generation->message->toolCalls[0]->function->name)
        ->toBe(SchemaTool::NAME);
})->skip();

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
})->skip();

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
})->skip();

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
})->skip();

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
})->skip();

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
})->skip();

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
})->skip();
