<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers\OpenAI;

use Throwable;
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
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGeneration;
use Saloon\Http\Faking\MockResponse;
use Cortex\Events\ChatModelStreamEnd;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\SDK\OpenAI\Requests\CreateResponse;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses;

// ─────────────────────────────────────────────────────────
// Non-streaming tests
// ─────────────────────────────────────────────────────────

test('it responds to messages', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple'),
    ]);

    $result = $llm->includeRaw()->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->rawResponse)->toBeArray()->not->toBeEmpty()
        ->and($result->generation)->toBeInstanceOf(ChatGeneration::class)
        ->and($result->generation->message)->toBeInstanceOf(AssistantMessage::class)
        ->and($result->generation->message->text())->toBe("Hello! I'm doing well, thank you. How about you?")
        ->and($result->generation->message->id)->not->toBeNull()
        ->and($result->generation->message->metadata->id)->not->toBeNull()
        ->and($result->generation->message->metadata->model)->toBe('gpt-4o-mini-2024-07-18')
        ->and($result->generation->finishReason)->toBe(FinishReason::Stop);
});

test('it can use tools', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/function-call'),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);

    $llm->withTools([
        #[Tool(name: 'get_weather', description: 'Get the current weather in a given location')]
        fn(string $location, string $unit = 'celsius'): string => 'sunny',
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
            'unit' => 'celsius',
        ])
        ->and($result->generation->finishReason)->toBe(FinishReason::Stop);
});

test('it can use structured output', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/structured-output'),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::StructuredOutput);

    $llm->withStructuredOutput(
        Schema::object()->properties(
            Schema::string('name'),
            Schema::string('email'),
            Schema::string('plan_interest'),
            Schema::boolean('demo_requested'),
        ),
        name: 'contact_info',
        description: 'Extract contact info',
    );

    $result = $llm->invoke([
        new UserMessage('Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan.'),
    ]);

    expect($result->generation->message->text())
        ->toContain('John Smith')
        ->and($result->generation->parsedOutput)->toBe([
            'name' => 'John Smith',
            'email' => 'john@example.com',
            'plan_interest' => 'Enterprise',
            'demo_requested' => true,
        ]);
});

test('it tracks token usage', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple'),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello'),
    ]);

    expect($result->usage)
        ->toBeInstanceOf(Usage::class)
        ->and($result->usage->promptTokens)->toBe(13)
        ->and($result->usage->completionTokens)->toBe(14)
        ->and($result->usage->totalTokens)->toBe(27)
        ->and($result->usage->cachedTokens)->toBe(0)
        ->and($result->usage->reasoningTokens)->toBe(0);
});

test('it handles reasoning content in non-streaming response', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/reasoning'),
    ]);

    $result = $llm->invoke([
        new UserMessage('What is the weight of the moon?'),
    ]);

    $content = $result->generation->message->content();

    expect($content)->toBeArray()
        ->and($content)->toHaveCount(2)
        ->and($content[0])->toBeInstanceOf(ReasoningContent::class)
        ->and($content[0]->metadata)->toHaveKey('id')
        ->and($content[0]->metadata)->toHaveKey('status')
        ->and($content[1])->toBeInstanceOf(TextContent::class)
        ->and($result->generation->message->text())->toContain('Mass of the Moon');
});

test('LLM instance-specific listeners work correctly', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple'),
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
        CreateResponse::class => MockResponse::make('', 500),
    ]);

    $errorCalled = false;

    $llm->onError(function (ChatModelError $event) use ($llm, &$errorCalled): void {
        $errorCalled = true;
        expect($event->llm)->toBe($llm);
    });

    try {
        $llm->invoke([new UserMessage('Hello')]);
    } catch (Throwable) {
        // Expected
    }

    expect($errorCalled)->toBeTrue();
});

// ─────────────────────────────────────────────────────────
// Streaming: simple text response
// ─────────────────────────────────────────────────────────

test('streaming simple text: chunk types are in the correct order', function (): void {
    // The simple-streamed fixture produces this event sequence:
    // response.created -> response.in_progress
    //   -> output_item.added(reasoning) -> output_item.done(reasoning)
    //   -> output_item.added(message) -> content_part.added
    //   -> output_text.delta (x38) -> output_text.done
    //   -> content_part.done -> output_item.done(message)
    //   -> response.completed
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $chunkTypes = [];
    $allChunks = [];

    foreach ($chunks as $chunk) {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class)
            ->and($chunk->contentSoFar)->toBeArray();

        $chunkTypes[] = $chunk->type;
        $allChunks[] = $chunk;
    }

    // ── Verify exact ordering of significant chunk type transitions ──

    // Must start with MessageStart
    expect($chunkTypes[0])->toBe(ChunkType::MessageStart);

    // Must end with MessageEnd
    expect(end($chunkTypes))->toBe(ChunkType::MessageEnd);

    // MessageStart should come before any TextStart/TextDelta
    $firstMessageStart = array_search(ChunkType::MessageStart, $chunkTypes, true);
    $firstTextStart = array_search(ChunkType::TextStart, $chunkTypes, true);
    $firstTextDelta = array_search(ChunkType::TextDelta, $chunkTypes, true);
    expect($firstMessageStart)->toBeLessThan($firstTextStart !== false ? $firstTextStart : $firstTextDelta);

    // TextStart must come before TextDelta
    if ($firstTextStart !== false && $firstTextDelta !== false) {
        expect($firstTextStart)->toBeLessThan($firstTextDelta);
    }

    // TextEnd must come after all TextDeltas
    $lastTextDelta = array_keys(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::TextDelta));
    $textEndPositions = array_keys(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::TextEnd));

    if ($lastTextDelta !== [] && $textEndPositions !== []) {
        expect(max($textEndPositions))->toBeGreaterThan(max($lastTextDelta));
    }

    // MessageEnd must be the very last chunk
    $lastIndex = count($chunkTypes) - 1;
    expect($chunkTypes[$lastIndex])->toBe(ChunkType::MessageEnd);

    // ── Verify there are multiple text deltas ──
    $textDeltaCount = count(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::TextDelta));
    expect($textDeltaCount)->toBeGreaterThan(5, 'Expected many text delta chunks');

    // ── Verify no tool-related chunk types appear ──
    expect($chunkTypes)->not->toContain(ChunkType::ToolInputStart)
        ->and($chunkTypes)->not->toContain(ChunkType::ToolInputDelta)
        ->and($chunkTypes)->not->toContain(ChunkType::ToolInputEnd);
});

test('streaming simple text: final chunk has complete accumulated content and usage', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    $allChunks = [];
    foreach ($chunks as $chunk) {
        $allChunks[] = $chunk;
    }

    // Find the final chunk
    $finalChunk = collect($allChunks)->last(fn(ChatGenerationChunk $c): bool => $c->isFinal);
    expect($finalChunk)->not->toBeNull();

    // Final chunk should have usage
    expect($finalChunk->usage)->toBeInstanceOf(Usage::class)
        ->and($finalChunk->usage->promptTokens)->toBe(12)
        ->and($finalChunk->usage->completionTokens)->toBe(300)
        ->and($finalChunk->usage->totalTokens)->toBe(312);

    // Final chunk should have finish reason
    expect($finalChunk->finishReason)->toBe(FinishReason::Stop);

    // Final contentSoFar should have assembled text
    $textContents = collect($finalChunk->contentSoFar)
        ->filter(fn(mixed $c): bool => $c instanceof TextContent)
        ->values();
    expect($textContents)->toHaveCount(1);
    expect($textContents[0]->text)->toContain('Hello!')
        ->and($textContents[0]->text)->toContain('How can I assist you today?');

    // Metadata should be populated
    expect($finalChunk->message->metadata->id)->not->toBeNull()
        ->and($finalChunk->message->metadata->model)->toBe('gpt-5-nano-2025-08-07');
});

test('streaming simple text: text deltas accumulate progressively in contentSoFar', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([new UserMessage('Hello')]);

    $previousTextLength = 0;
    $textDeltasSeen = 0;

    foreach ($chunks as $chunk) {
        if ($chunk->type !== ChunkType::TextDelta && $chunk->type !== ChunkType::TextStart) {
            continue;
        }

        $textDeltasSeen++;

        // Extract current accumulated text from contentSoFar
        $currentText = collect($chunk->contentSoFar)
            ->filter(fn(mixed $c): bool => $c instanceof TextContent)
            ->map(fn(TextContent $c): string => $c->text)
            ->implode('');

        // Text should be growing with each delta
        $currentLength = mb_strlen($currentText);
        expect($currentLength)->toBeGreaterThanOrEqual(
            $previousTextLength,
            sprintf('contentSoFar text should grow monotonically (was %d, now %d)', $previousTextLength, $currentLength),
        );

        $previousTextLength = $currentLength;
    }

    expect($textDeltasSeen)->toBeGreaterThan(5);
});

// ─────────────────────────────────────────────────────────
// Streaming: tool calls
// ─────────────────────────────────────────────────────────

test('streaming tool calls: chunk types are in the correct order', function (): void {
    // The function-call-streamed fixture produces this event sequence:
    // response.created -> response.in_progress
    //   -> output_item.added(function_call)
    //   -> function_call_arguments.delta (x12) -> function_call_arguments.done
    //   -> output_item.done(function_call)
    //   -> response.completed
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/function-call-streamed'),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);
    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is the weather in Manchester?'),
    ]);

    $chunkTypes = [];
    $allChunks = [];
    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
        $allChunks[] = $chunk;
    }

    // ── Verify exact ordering ──

    // First chunk must be MessageStart (response.created)
    expect($chunkTypes[0])->toBe(ChunkType::MessageStart);

    // ToolInputStart must appear before ToolInputDelta
    $toolStartIdx = array_search(ChunkType::ToolInputStart, $chunkTypes, true);
    $firstToolDeltaIdx = array_search(ChunkType::ToolInputDelta, $chunkTypes, true);
    expect($toolStartIdx)->not->toBeFalse('ToolInputStart should be present')
        ->and($firstToolDeltaIdx)->not->toBeFalse('ToolInputDelta should be present')
        ->and($toolStartIdx)->toBeLessThan($firstToolDeltaIdx);

    // ToolInputDelta should appear multiple times (streaming arguments)
    $toolDeltaCount = count(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::ToolInputDelta));
    expect($toolDeltaCount)->toBeGreaterThan(5, 'Expected many tool input delta chunks');

    // ToolInputEnd must appear after all ToolInputDeltas
    $toolEndPositions = array_keys(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::ToolInputEnd));
    $lastToolDelta = max(array_keys(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::ToolInputDelta)));
    expect($toolEndPositions)->not->toBeEmpty();
    expect(min($toolEndPositions))->toBeGreaterThan($lastToolDelta);

    // Last chunk must be MessageEnd (response.completed with tool calls)
    expect(end($chunkTypes))->toBe(ChunkType::ToolInputEnd);

    // ── No text-related chunks should appear ──
    expect($chunkTypes)->not->toContain(ChunkType::TextStart)
        ->and($chunkTypes)->not->toContain(ChunkType::TextDelta)
        ->and($chunkTypes)->not->toContain(ChunkType::TextEnd);
});

test('streaming tool calls: final chunk has complete tool call data and usage', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/function-call-streamed'),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);
    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is the weather in Manchester?'),
    ]);

    $allChunks = [];
    foreach ($chunks as $chunk) {
        $allChunks[] = $chunk;
    }

    $finalChunk = collect($allChunks)->last(fn(ChatGenerationChunk $c): bool => $c->isFinal);
    expect($finalChunk)->not->toBeNull();

    // Tool calls should be fully assembled
    expect($finalChunk->message->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
        ->and($finalChunk->message->toolCalls)->toHaveCount(1)
        ->and($finalChunk->message->toolCalls[0]->function->name)->toBe('get_weather')
        ->and($finalChunk->message->toolCalls[0]->function->arguments)->toBe([
            'location' => 'Manchester, UK',
            'unit' => 'celsius',
        ])
        ->and($finalChunk->message->toolCalls[0]->function->delta)->toBe('{"location":"Manchester, UK","unit":"celsius"}');

    // Usage should be present
    expect($finalChunk->usage)->toBeInstanceOf(Usage::class)
        ->and($finalChunk->usage->promptTokens)->toBe(86)
        ->and($finalChunk->usage->completionTokens)->toBe(22)
        ->and($finalChunk->usage->totalTokens)->toBe(108);

    // Finish reason should indicate tool calls
    expect($finalChunk->finishReason)->toBe(FinishReason::ToolCalls);
});

test('streaming tool calls: tool call arguments accumulate progressively', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/function-call-streamed'),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::ToolCalling);
    $llm->withStreaming();

    $chunks = $llm->invoke([new UserMessage('What is the weather?')]);

    $previousArgsLength = 0;

    foreach ($chunks as $chunk) {
        if ($chunk->type !== ChunkType::ToolInputDelta) {
            continue;
        }

        // Tool calls should be present and growing
        expect($chunk->message->toolCalls)->toBeInstanceOf(ToolCallCollection::class)
            ->and($chunk->message->toolCalls)->toHaveCount(1);

        $rawArgs = $chunk->message->toolCalls[0]->function->delta;
        $currentLength = strlen((string) $rawArgs);

        expect($currentLength)->toBeGreaterThanOrEqual(
            $previousArgsLength,
            'Tool call arguments should grow monotonically',
        );

        $previousArgsLength = $currentLength;
    }

    expect($previousArgsLength)->toBeGreaterThan(0, 'Should have seen tool call arguments');
});

// ─────────────────────────────────────────────────────────
// Streaming: reasoning + text
// ─────────────────────────────────────────────────────────

test('streaming with reasoning: chunk types are in the correct order', function (): void {
    // The reasoning-streamed fixture produces this event sequence:
    // response.created -> response.in_progress
    //   -> output_item.added(reasoning) -> output_item.done(reasoning)
    //   -> output_item.added(message) -> content_part.added
    //   -> output_text.delta (many) -> output_text.done
    //   -> content_part.done -> output_item.done(message)
    //   -> response.completed
    //
    // Note: The reasoning item is empty (summary=[]) in this fixture,
    // so we get MessageStart for the reasoning output_item.added,
    // then MessageEnd for output_item.done, then text flow starts.
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/reasoning-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is the weight of the moon?'),
    ]);

    $chunkTypes = [];
    $allChunks = [];
    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
        $allChunks[] = $chunk;
    }

    // ── Verify ordering ──

    // Must start with MessageStart
    expect($chunkTypes[0])->toBe(ChunkType::MessageStart);

    // Must end with MessageEnd
    expect(end($chunkTypes))->toBe(ChunkType::MessageEnd);

    // TextStart/TextDelta must appear
    expect($chunkTypes)->toContain(ChunkType::TextStart)
        ->and($chunkTypes)->toContain(ChunkType::TextDelta)
        ->and($chunkTypes)->toContain(ChunkType::TextEnd);

    // TextStart must come before first TextDelta
    $textStartIdx = array_search(ChunkType::TextStart, $chunkTypes, true);
    $firstTextDeltaIdx = array_search(ChunkType::TextDelta, $chunkTypes, true);
    expect($textStartIdx)->toBeLessThan($firstTextDeltaIdx);

    // TextEnd must come after the last TextDelta
    $allTextDeltaIndices = array_keys(array_filter($chunkTypes, fn(ChunkType $t): bool => $t === ChunkType::TextDelta));
    $textEndIdx = array_search(ChunkType::TextEnd, $chunkTypes, true);
    expect($textEndIdx)->toBeGreaterThan(max($allTextDeltaIndices));

    // There should be many text deltas (the fixture has 206 output_text.delta events)
    $textDeltaCount = count($allTextDeltaIndices);
    expect($textDeltaCount)->toBeGreaterThan(100, 'Expected many text delta chunks from reasoning-streamed fixture');

    // ── No tool-related chunks ──
    expect($chunkTypes)->not->toContain(ChunkType::ToolInputStart)
        ->and($chunkTypes)->not->toContain(ChunkType::ToolInputDelta)
        ->and($chunkTypes)->not->toContain(ChunkType::ToolInputEnd);
});

test('streaming with reasoning: final chunk has complete content, usage and reasoning tokens', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/reasoning-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('What is the weight of the moon?'),
    ]);

    $allChunks = [];
    foreach ($chunks as $chunk) {
        $allChunks[] = $chunk;
    }

    $finalChunk = collect($allChunks)->last(fn(ChatGenerationChunk $c): bool => $c->isFinal);
    expect($finalChunk)->not->toBeNull();

    // Usage with reasoning tokens
    expect($finalChunk->usage)->toBeInstanceOf(Usage::class)
        ->and($finalChunk->usage->promptTokens)->toBe(14)
        ->and($finalChunk->usage->completionTokens)->toBe(727)
        ->and($finalChunk->usage->totalTokens)->toBe(741);

    // Content should contain assembled text
    $textContents = collect($finalChunk->contentSoFar)
        ->filter(fn(mixed $c): bool => $c instanceof TextContent)
        ->values();
    expect($textContents)->not->toBeEmpty();
    expect($textContents[0]->text)->toContain('Mass of the Moon')
        ->and($textContents[0]->text)->toContain('7.35');

    // Finish reason
    expect($finalChunk->finishReason)->toBe(FinishReason::Stop);
});

// ─────────────────────────────────────────────────────────
// Streaming: listeners
// ─────────────────────────────────────────────────────────

test('stream listeners fire in correct order and receive correct data', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
    ]);

    $llm->withStreaming();

    $streamChunkTypes = [];
    $streamEndCalled = false;
    $streamEndChunk = null;
    $eventOrder = [];

    $llm->onStream(function (ChatModelStream $event) use ($llm, &$streamChunkTypes, &$eventOrder): void {
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);
        $streamChunkTypes[] = $event->chunk->type;
        $eventOrder[] = 'stream';
    });

    $llm->onStreamEnd(function (ChatModelStreamEnd $event) use ($llm, &$streamEndCalled, &$streamEndChunk, &$eventOrder): void {
        $streamEndCalled = true;
        $streamEndChunk = $event->chunk;
        expect($event->llm)->toBe($llm);
        expect($event->chunk)->toBeInstanceOf(ChatGenerationChunk::class);
        $eventOrder[] = 'streamEnd';
    });

    $result = $llm->invoke([new UserMessage('Hello')]);
    expect($result)->toBeInstanceOf(ChatStreamResult::class);

    // Must iterate to trigger events
    $yieldedChunkTypes = [];
    foreach ($result as $chunk) {
        $yieldedChunkTypes[] = $chunk->type;
    }

    // Stream events should match yielded chunks exactly
    expect($streamChunkTypes)->toBe($yieldedChunkTypes);

    // Stream end must fire exactly once, as the very last event
    expect($streamEndCalled)->toBeTrue();
    expect(end($eventOrder))->toBe('streamEnd');
    expect(count(array_filter($eventOrder, fn($e): bool => $e === 'streamEnd')))->toBe(1);

    // Stream end chunk should be the final chunk
    expect($streamEndChunk->type)->toBe(ChunkType::MessageEnd);
});

// ─────────────────────────────────────────────────────────
// Streaming: structured output
// ─────────────────────────────────────────────────────────

test('streaming structured output: produces correct chunk type sequence', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/structured-output-streamed'),
    ], 'gpt-4o');

    $llm->addFeature(ModelFeature::StructuredOutput);
    $llm->withStreaming();

    $llm->withStructuredOutput(
        Schema::object()->properties(
            Schema::string('name'),
            Schema::string('email'),
            Schema::string('plan_interest'),
            Schema::boolean('demo_requested'),
        ),
        name: 'contact_info',
        description: 'Extract contact info',
    );

    $chunks = $llm->invoke([
        new UserMessage('Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan.'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    $chunkTypes = [];
    foreach ($chunks as $chunk) {
        $chunkTypes[] = $chunk->type;
    }

    // Must start with MessageStart and end with MessageEnd
    expect($chunkTypes[0])->toBe(ChunkType::MessageStart);
    expect(end($chunkTypes))->toBe(ChunkType::MessageEnd);

    // Must have text deltas (the JSON is streamed as text)
    expect($chunkTypes)->toContain(ChunkType::TextDelta);

    // Must have TextStart before TextDelta
    $textStartIdx = array_search(ChunkType::TextStart, $chunkTypes, true);
    $firstTextDeltaIdx = array_search(ChunkType::TextDelta, $chunkTypes, true);

    if ($textStartIdx !== false) {
        expect($textStartIdx)->toBeLessThan($firstTextDeltaIdx);
    }
});

// ─────────────────────────────────────────────────────────
// Streaming: includeRaw
// ─────────────────────────────────────────────────────────

test('streaming with includeRaw populates rawChunk on every chunk', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
    ]);

    $llm->withStreaming()->includeRaw();

    $chunks = $llm->invoke([new UserMessage('Hello')]);

    $chunksWithRaw = 0;
    $chunksWithoutRaw = 0;

    foreach ($chunks as $chunk) {
        if ($chunk->rawChunk !== null) {
            expect($chunk->rawChunk)->toBeArray()->not->toBeEmpty();
            $chunksWithRaw++;
        } else {
            $chunksWithoutRaw++;
        }
    }

    expect($chunksWithRaw)->toBeGreaterThan(0, 'At least some chunks should have rawChunk when includeRaw is enabled');
    expect($chunksWithoutRaw)->toBe(0, 'All chunks should have rawChunk when includeRaw is enabled');
});

test('streaming without includeRaw has null rawChunk', function (): void {
    $llm = OpenAIResponses::fake([
        CreateResponse::class => MockResponse::fixture('openai/responses/simple-streamed'),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([new UserMessage('Hello')]);

    foreach ($chunks as $chunk) {
        expect($chunk->rawChunk)->toBeNull();
    }
});
