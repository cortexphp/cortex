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
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\SDK\Anthropic\Requests\CreateMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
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

    $hasToolInputChunks = false;
    $finalChunk = null;

    $result->each(function (ChatGenerationChunk $chunk) use (&$hasToolInputChunks, &$finalChunk): void {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class);

        if ($chunk->type === ChunkType::ToolInputStart || $chunk->type === ChunkType::ToolInputDelta) {
            $hasToolInputChunks = true;
        }

        if ($chunk->isFinal) {
            $finalChunk = $chunk;
        }
    });

    expect($hasToolInputChunks)->toBeTrue('Expected at least one chunk to have tool input')
        ->and($finalChunk)->not->toBeNull('Expected a final chunk');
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
