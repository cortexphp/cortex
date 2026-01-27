<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers\Anthropic;

use Cortex\LLM\Data\Usage;
use Cortex\Attributes\Tool;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\FunctionCall;
use Saloon\Http\Faking\MockClient;
use Cortex\LLM\Data\ChatGeneration;
use Saloon\Http\Faking\MockResponse;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\SDK\Anthropic\Requests\CreateMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;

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
    $output = $chunks->reduce(function (string $carry, ChatGenerationChunk $chunk) use (&$allChunks): string {
        $allChunks[] = $chunk;

        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class)
            ->and($chunk->contentSoFar)->toBeArray();

        // Verify contentSoFar contains content objects
        foreach ($chunk->contentSoFar as $content) {
            expect($content instanceof TextContent || $content instanceof ReasoningContent)->toBeTrue();
        }

        return $carry . ($chunk->message->text() ?? '');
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
                expect($content->reasoning)->toBeString();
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

test('it emits correct chunk types for content block end events', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/thinking-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->stream([
        new UserMessage('What is the mass of the Moon?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $chunkTypes = [];

    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
    }

    // Verify we have the correct sequence of chunk types
    // The thinking-streamed fixture has: thinking block (index 0) then text block (index 1)
    expect($chunkTypes)->toContain(ChunkType::MessageStart)
        ->and($chunkTypes)->toContain(ChunkType::ReasoningStart)
        ->and($chunkTypes)->toContain(ChunkType::ReasoningDelta)
        ->and($chunkTypes)->toContain(ChunkType::ReasoningEnd)
        ->and($chunkTypes)->toContain(ChunkType::TextStart)
        ->and($chunkTypes)->toContain(ChunkType::TextDelta)
        ->and($chunkTypes)->toContain(ChunkType::TextEnd);

    // Verify the order: ReasoningEnd should come before TextStart
    $reasoningEndIndex = array_search(ChunkType::ReasoningEnd, $chunkTypes, true);
    $textStartIndex = array_search(ChunkType::TextStart, $chunkTypes, true);

    expect($reasoningEndIndex)->toBeLessThan($textStartIndex);
});

test('it emits TextEnd for text-only streaming', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->stream([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $chunkTypes = [];

    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
    }

    // Verify we have the correct chunk types for text-only streaming
    expect($chunkTypes)->toContain(ChunkType::MessageStart)
        ->and($chunkTypes)->toContain(ChunkType::TextStart)
        ->and($chunkTypes)->toContain(ChunkType::TextDelta)
        ->and($chunkTypes)->toContain(ChunkType::TextEnd);

    // Verify we don't have any reasoning chunk types
    expect($chunkTypes)->not->toContain(ChunkType::ReasoningStart)
        ->and($chunkTypes)->not->toContain(ChunkType::ReasoningDelta)
        ->and($chunkTypes)->not->toContain(ChunkType::ReasoningEnd);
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

test('it can stream with structured output', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output-streamed'),
    ]);

    $llm->addFeature(ModelFeature::StructuredOutput);
    $llm->withStreaming();

    $llm->withStructuredOutput(
        Schema::object()
            ->properties(
                Schema::string('name')->required(),
                Schema::string('email')->required(),
                Schema::string('plan_interest')->required(),
                Schema::boolean('demo_requested')->required(),
            )
            ->additionalProperties(false),
    );

    $result = $llm->invoke([
        new UserMessage('Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    $hasValidParsedOutput = false;

    $result->each(function (ChatGenerationChunk $chunk) use (&$hasValidParsedOutput): void {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class);

        // Check if this chunk has the parsed output we expect
        if ($chunk->isFinal) {
            expect($chunk->parsedOutput)->toBe([
                'name' => 'John Smith',
                'email' => 'john@example.com',
                'plan_interest' => 'Enterprise',
                'demo_requested' => true,
            ]);

            $hasValidParsedOutput = true;
        }
    });

    expect($hasValidParsedOutput)->toBeTrue('Expected at least one chunk to have valid parsed output');
});

test('it can stream with tool calls', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use-streamed'),
    ]);

    $llm->addFeature(ModelFeature::ToolCalling);
    $llm->withStreaming();

    $llm->withTools([
        #[Tool(name: 'get_weather', description: 'Get the current weather in a given location')]
        fn(string $location): string => sprintf('The weather in %s is raining', $location),
    ]);

    $result = $llm->invoke([
        new UserMessage('What is the weather in Manchester?'),
    ]);

    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    $chunkTypes = [];

    /** @var \Cortex\LLM\Data\ChatGenerationChunk|null $toolInputEndChunk */
    $toolInputEndChunk = null;
    $toolCallsAccumulated = false;

    $result->each(function (ChatGenerationChunk $chunk) use (&$chunkTypes, &$toolInputEndChunk, &$toolCallsAccumulated): void {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class);

        $chunkTypes[] = $chunk->type;

        // Check if tool calls are being accumulated
        if ($chunk->message->toolCalls !== null && $chunk->message->toolCalls->isNotEmpty()) {
            $toolCallsAccumulated = true;
        }

        if ($chunk->type === ChunkType::ToolInputEnd) {
            $toolInputEndChunk = $chunk;
        }
    });

    // Verify we have the correct chunk types for tool call streaming
    expect($chunkTypes)->toContain(ChunkType::MessageStart)
        ->and($chunkTypes)->toContain(ChunkType::ToolInputStart)
        ->and($chunkTypes)->toContain(ChunkType::ToolInputDelta)
        ->and($chunkTypes)->toContain(ChunkType::ToolInputEnd);

    // Verify tool calls were accumulated during streaming
    expect($toolCallsAccumulated)->toBeTrue('Expected tool calls to be accumulated during streaming');

    // Verify the ToolInputEnd chunk has the complete tool call
    expect($toolInputEndChunk)->not->toBeNull('Expected a ToolInputEnd chunk')
        ->and($toolInputEndChunk->message->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
        ->and($toolInputEndChunk->message->toolCalls)->toHaveCount(1)
        ->and($toolInputEndChunk->message->toolCalls[0])->toBeInstanceOf(ToolCall::class)
        ->and($toolInputEndChunk->message->toolCalls[0]->id)->toBe('toolu_017cgnjBthRJC2WTaB6As9FB')
        ->and($toolInputEndChunk->message->toolCalls[0]->function)->toBeInstanceOf(FunctionCall::class)
        ->and($toolInputEndChunk->message->toolCalls[0]->function->name)->toBe('get_weather')
        ->and($toolInputEndChunk->message->toolCalls[0]->function->arguments)->toBe([
            'location' => 'Manchester, UK',
        ]);
});

test('it can use structured output with a class', function (): void {
    // structured-output.json returns:
    // {"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output'),
    ]);

    $llm->addFeature(ModelFeature::StructuredOutput);

    class AnthropicProspect
    {
        public function __construct(
            public string $name,
            public string $email,
            public string $plan_interest,
            public bool $demo_requested,
        ) {}
    }

    $llm->withStructuredOutput(AnthropicProspect::class);

    $result = $llm->invoke('Extract the key information from this email');

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->parsedOutput)->toBeInstanceOf(AnthropicProspect::class)
        ->and($result->parsedOutput->name)->toBe('John Smith')
        ->and($result->parsedOutput->email)->toBe('john@example.com')
        ->and($result->parsedOutput->plan_interest)->toBe('Enterprise')
        ->and($result->parsedOutput->demo_requested)->toBeTrue();
});

test('it can set temperature and max tokens', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $result = $llm->withTemperature(0.7)->withMaxTokens(100)->invoke([
        new UserMessage('Hello'),
    ]);

    // Verify the request completes successfully with the configured parameters
    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->generation->message->content)->toBeArray()
        ->toContainOnlyInstancesOf(TextContent::class);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        return $request->body()->get('temperature') === 0.7 && $request->body()->get('max_tokens') === 100;
    });
});

test('it tracks token usage', function (): void {
    // The simple.json fixture includes usage: input_tokens: 13, output_tokens: 30
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result->usage)
        ->toBeInstanceOf(Usage::class)
        ->and($result->usage->promptTokens)->toBe(13)
        ->and($result->usage->completionTokens)->toBe(30);
});

test('it formats tool messages as tool_result content blocks', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('What is the weather?'),
        new AssistantMessage(
            toolCalls: new ToolCallCollection([
                new ToolCall('tool_123', new FunctionCall('get_weather', [
                    'location' => 'London',
                ])),
            ]),
        ),
        new ToolMessage('The weather in London is sunny and 22°C', 'tool_123'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        // The third message should be the tool result
        $toolResultMessage = $messages[2];

        return $toolResultMessage['role'] === 'user'
            && $toolResultMessage['content'][0]['type'] === 'tool_result'
            && $toolResultMessage['content'][0]['tool_use_id'] === 'tool_123'
            && $toolResultMessage['content'][0]['content'] === 'The weather in London is sunny and 22°C';
    });
});

test('it formats assistant messages with tool calls as tool_use content blocks', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('What is the weather?'),
        new AssistantMessage(
            content: 'Let me check the weather for you.',
            toolCalls: new ToolCallCollection([
                new ToolCall('tool_abc', new FunctionCall('get_weather', [
                    'location' => 'Paris',
                ])),
            ]),
        ),
        new ToolMessage('Rainy, 15°C', 'tool_abc'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        // The second message should be the assistant message with tool call
        $assistantMessage = $messages[1];

        // Should have text content and tool_use content
        $hasTextContent = false;
        $hasToolUse = false;

        foreach ($assistantMessage['content'] as $block) {
            if ($block['type'] === 'text' && $block['text'] === 'Let me check the weather for you.') {
                $hasTextContent = true;
            }

            if ($block['type'] === 'tool_use'
                && $block['id'] === 'tool_abc'
                && $block['name'] === 'get_weather'
                && (array) $block['input'] === [
                    'location' => 'Paris',
                ]) {
                $hasToolUse = true;
            }
        }

        return $assistantMessage['role'] === 'assistant' && $hasTextContent && $hasToolUse;
    });
});

test('it formats assistant messages with multiple tool calls', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('Compare weather in London and Paris'),
        new AssistantMessage(
            toolCalls: new ToolCallCollection([
                new ToolCall('tool_1', new FunctionCall('get_weather', [
                    'location' => 'London',
                ])),
                new ToolCall('tool_2', new FunctionCall('get_weather', [
                    'location' => 'Paris',
                ])),
            ]),
        ),
        new ToolMessage('Sunny, 20°C', 'tool_1'),
        new ToolMessage('Rainy, 15°C', 'tool_2'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        $assistantMessage = $messages[1];

        // Should have two tool_use blocks
        $toolUseBlocks = array_filter(
            $assistantMessage['content'],
            fn(array $block): bool => $block['type'] === 'tool_use',
        );

        return count($toolUseBlocks) === 2;
    });
});

test('it formats user messages with text content', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage([
            new TextContent('Hello, how are you?'),
        ]),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');
        $userMessage = $messages[0];

        return $userMessage['role'] === 'user'
            && $userMessage['content'][0]['type'] === 'text'
            && $userMessage['content'][0]['text'] === 'Hello, how are you?';
    });
});

test('it formats image content with URL', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->addFeature(ModelFeature::Vision);

    $llm->invoke([
        new UserMessage([
            new TextContent('What is in this image?'),
            new ImageContent('https://example.com/image.jpg'),
        ]),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');
        $userMessage = $messages[0];

        $hasText = false;
        $hasImage = false;

        foreach ($userMessage['content'] as $block) {
            if ($block['type'] === 'text' && $block['text'] === 'What is in this image?') {
                $hasText = true;
            }

            if ($block['type'] === 'image'
                && $block['source']['type'] === 'url'
                && $block['source']['url'] === 'https://example.com/image.jpg') {
                $hasImage = true;
            }
        }

        return $hasText && $hasImage;
    });
});

test('it formats image content with base64 data URL', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->addFeature(ModelFeature::Vision);

    $base64Data = base64_encode('fake-image-data');
    $dataUrl = 'data:image/png;base64,' . $base64Data;

    $llm->invoke([
        new UserMessage([
            new TextContent('Describe this image'),
            new ImageContent($dataUrl),
        ]),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request) use ($base64Data): bool {
        $messages = $request->body()->get('messages');
        $userMessage = $messages[0];

        $hasImage = false;

        foreach ($userMessage['content'] as $block) {
            if ($block['type'] === 'image'
                && $block['source']['type'] === 'base64'
                && $block['source']['media_type'] === 'image/png'
                && $block['source']['data'] === $base64Data) {
                $hasImage = true;
            }
        }

        return $hasImage;
    });
});

test('it handles string content in user messages', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('Simple string message'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');
        $userMessage = $messages[0];

        return $userMessage['role'] === 'user'
            && $userMessage['content'] === 'Simple string message';
    });
});

test('it handles assistant messages without tool calls', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('Hello'),
        new AssistantMessage('Hi there!'),
        new UserMessage('How are you?'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');
        $assistantMessage = $messages[1];

        // Should have text content block
        return $assistantMessage['role'] === 'assistant'
            && $assistantMessage['content'][0]['type'] === 'text'
            && $assistantMessage['content'][0]['text'] === 'Hi there!';
    });
});

test('it merges consecutive tool messages into a single user message', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('Compare weather in London and Paris'),
        new AssistantMessage(
            toolCalls: new ToolCallCollection([
                new ToolCall('tool_1', new FunctionCall('get_weather', [
                    'location' => 'London',
                ])),
                new ToolCall('tool_2', new FunctionCall('get_weather', [
                    'location' => 'Paris',
                ])),
            ]),
        ),
        new ToolMessage('Sunny, 20°C', 'tool_1'),
        new ToolMessage('Rainy, 15°C', 'tool_2'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        // Should have exactly 3 messages: user, assistant, user (merged tool results)
        if (count($messages) !== 3) {
            return false;
        }

        // Third message should be a single user message with both tool results
        $toolResultsMessage = $messages[2];

        if ($toolResultsMessage['role'] !== 'user') {
            return false;
        }

        // Should have 2 tool_result content blocks
        if (count($toolResultsMessage['content']) !== 2) {
            return false;
        }

        $firstResult = $toolResultsMessage['content'][0];
        $secondResult = $toolResultsMessage['content'][1];

        return $firstResult['type'] === 'tool_result'
            && $firstResult['tool_use_id'] === 'tool_1'
            && $firstResult['content'] === 'Sunny, 20°C'
            && $secondResult['type'] === 'tool_result'
            && $secondResult['tool_use_id'] === 'tool_2'
            && $secondResult['content'] === 'Rainy, 15°C';
    });
});

test('it does not merge non-consecutive tool messages', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    $llm->invoke([
        new UserMessage('What is the weather?'),
        new AssistantMessage(
            toolCalls: new ToolCallCollection([
                new ToolCall('tool_1', new FunctionCall('get_weather', [
                    'location' => 'London',
                ])),
            ]),
        ),
        new ToolMessage('Sunny', 'tool_1'),
        new AssistantMessage('The weather in London is sunny. Want to check another city?'),
        new UserMessage('Yes, check Paris'),
        new AssistantMessage(
            toolCalls: new ToolCallCollection([
                new ToolCall('tool_2', new FunctionCall('get_weather', [
                    'location' => 'Paris',
                ])),
            ]),
        ),
        new ToolMessage('Rainy', 'tool_2'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        // Should have 7 messages (tool messages not merged because they're not consecutive)
        if (count($messages) !== 7) {
            return false;
        }

        // First tool result at index 2
        $firstToolResult = $messages[2];
        // Second tool result at index 6
        $secondToolResult = $messages[6];

        return $firstToolResult['role'] === 'user'
            && count($firstToolResult['content']) === 1
            && $firstToolResult['content'][0]['tool_use_id'] === 'tool_1'
            && $secondToolResult['role'] === 'user'
            && count($secondToolResult['content']) === 1
            && $secondToolResult['content'][0]['tool_use_id'] === 'tool_2';
    });
});

test('it passes thinking blocks back unmodified in multi-turn conversations', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    // Simulate a previous assistant response with thinking content
    $previousAssistantMessage = new AssistantMessage(
        content: [
            new ReasoningContent(
                reasoning: 'Let me think about this carefully...',
                metadata: [
                    'signature' => 'sha256:abc123',
                    'type' => 'thinking',
                ],
            ),
            new TextContent('The answer is 42.'),
        ],
    );

    $llm->invoke([
        new UserMessage('What is the meaning of life?'),
        $previousAssistantMessage,
        new UserMessage('Can you explain more?'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        // The second message should be the assistant message with thinking block
        $assistantMessage = $messages[1];

        if ($assistantMessage['role'] !== 'assistant') {
            return false;
        }

        // Should have thinking block and text block
        $hasThinking = false;
        $hasText = false;

        foreach ($assistantMessage['content'] as $block) {
            if ($block['type'] === 'thinking'
                && $block['thinking'] === 'Let me think about this carefully...'
                && $block['signature'] === 'sha256:abc123') {
                $hasThinking = true;
            }

            if ($block['type'] === 'text' && $block['text'] === 'The answer is 42.') {
                $hasText = true;
            }
        }

        return $hasThinking && $hasText;
    });
});

test('it passes redacted thinking blocks back correctly', function (): void {
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
    ]);

    // Simulate a previous assistant response with redacted thinking content
    $previousAssistantMessage = new AssistantMessage(
        content: [
            new ReasoningContent(
                reasoning: 'REDACTED_DATA',
                metadata: [
                    'type' => 'redacted_thinking',
                    'signature' => 'sha256:abc123',
                ],
            ),
            new TextContent('Based on my analysis, the result is positive.'),
        ],
    );

    $llm->invoke([
        new UserMessage('Analyze this data'),
        $previousAssistantMessage,
        new UserMessage('Tell me more'),
    ]);

    MockClient::getGlobal()->assertSent(function (CreateMessage $request): bool {
        $messages = $request->body()->get('messages');

        // The second message should be the assistant message with redacted thinking block
        $assistantMessage = $messages[1];

        if ($assistantMessage['role'] !== 'assistant') {
            return false;
        }

        // Should have redacted_thinking block and text block
        $hasRedactedThinking = false;
        $hasText = false;

        foreach ($assistantMessage['content'] as $block) {
            if ($block['type'] === 'redacted_thinking' && $block['data'] === 'REDACTED_DATA') {
                $hasRedactedThinking = true;
            }

            if ($block['type'] === 'text' && $block['text'] === 'Based on my analysis, the result is positive.') {
                $hasText = true;
            }
        }

        return $hasRedactedThinking && $hasText;
    });
});
