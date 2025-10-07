<?php

declare(strict_types=1);

namespace Tests\Unit\LLM\Streaming;

use DateTimeImmutable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\Streaming\VercelDataStream;

beforeEach(function () {
    $this->stream = new VercelDataStream();
});

it('maps MessageStart chunk to start type with messageId', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'start')
        ->and($payload)->toHaveKey('messageId', 'msg_123');
});

it('maps MessageEnd chunk to finish type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'finish');
});

it('maps TextStart chunk to text-start type with id', function () {
    $metadata = new ResponseMetadata(
        id: 'resp_456',
        model: 'gpt-4',
        provider: \Cortex\ModelInfo\Enums\ModelProvider::OpenAI,
    );
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: '', metadata: $metadata),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'text-start')
        ->and($payload)->toHaveKey('id', 'resp_456');
});

it('maps TextDelta chunk to text-delta type with delta and id', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, '),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'text-delta')
        ->and($payload)->toHaveKey('delta', 'Hello, ')
        ->and($payload)->toHaveKey('id', 'msg_123')
        ->and($payload)->not->toHaveKey('content');
});

it('maps TextEnd chunk to text-end type with id', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'text-end')
        ->and($payload)->toHaveKey('id', 'msg_123');
});

it('maps ReasoningStart chunk to reasoning-start type with id', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'reasoning-start')
        ->and($payload)->toHaveKey('id', 'msg_123');
});

it('maps ReasoningDelta chunk to reasoning-delta type with delta', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Thinking step 1...'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'reasoning-delta')
        ->and($payload)->toHaveKey('delta', 'Thinking step 1...')
        ->and($payload)->toHaveKey('id', 'msg_123')
        ->and($payload)->not->toHaveKey('content');
});

it('maps ReasoningEnd chunk to reasoning-end type with id', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'reasoning-end')
        ->and($payload)->toHaveKey('id', 'msg_123');
});

it('maps ToolInputStart chunk to tool-input-start type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolInputStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-input-start');
});

it('maps ToolInputDelta chunk to tool-input-delta type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolInputDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-input-delta');
});

it('maps ToolInputEnd chunk to tool-input-available type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolInputEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-input-available');
});

it('maps ToolOutputEnd chunk to tool-output-available type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolOutputEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-output-available');
});

it('maps StepStart chunk to start-step type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::StepStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'start-step');
});

it('maps StepEnd chunk to finish-step type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::StepEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'finish-step');
});

it('maps Error chunk to error type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'An error occurred'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::Error,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'error')
        ->and($payload)->toHaveKey('content', 'An error occurred');
});

it('maps SourceDocument chunk to source-document type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::SourceDocument,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'source-document');
});

it('maps File chunk to file type', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::File,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'file');
});

it('includes tool calls in payload when present', function () {
    $toolCall = new ToolCall(
        id: 'call_123',
        function: new FunctionCall(
            name: 'get_weather',
            arguments: ['city' => 'San Francisco'],
        ),
    );

    $toolCalls = new ToolCallCollection([$toolCall]);

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: '', toolCalls: $toolCalls),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolInputEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('toolCalls')
        ->and($payload['toolCalls'])->toBeArray()
        ->and($payload['toolCalls'])->toHaveCount(1)
        ->and($payload['toolCalls'][0])->toHaveKey('id', 'call_123')
        ->and($payload['toolCalls'][0])->toHaveKey('function');
});

it('includes usage information when available', function () {
    $usage = new Usage(
        promptTokens: 10,
        completionTokens: 20,
    );

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        usage: $usage,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('usage')
        ->and($payload['usage'])->toHaveKey('prompt_tokens', 10)
        ->and($payload['usage'])->toHaveKey('completion_tokens', 20)
        ->and($payload['usage'])->toHaveKey('total_tokens', 30);
});

it('includes finish reason for final chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::Stop,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'stop');
});

it('does not include finish reason for non-final chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
        finishReason: null,
        isFinal: false,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->not->toHaveKey('finishReason');
});

it('uses metadata id over chunk id for text blocks when available', function () {
    $metadata = new ResponseMetadata(
        id: 'resp_meta_id',
        model: 'gpt-4',
        provider: \Cortex\ModelInfo\Enums\ModelProvider::OpenAI,
    );
    $chunk = new ChatGenerationChunk(
        id: 'msg_chunk_id',
        message: new AssistantMessage(content: 'test', metadata: $metadata),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('id', 'resp_meta_id');
});

it('falls back to chunk id when metadata id is not available', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_chunk_id',
        message: new AssistantMessage(content: 'test'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('id', 'msg_chunk_id');
});

it('does not add content key when delta is present', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('delta', 'Hello')
        ->and($payload)->not->toHaveKey('content');
});

it('adds content key when delta is not present and content is available', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Full message'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('content', 'Full message')
        ->and($payload)->not->toHaveKey('delta');
});

it('does not add content or delta when content is null', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: null),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->not->toHaveKey('content')
        ->and($payload)->not->toHaveKey('delta');
});

it('returns streamResponse closure that can be invoked', function () {
    $chunks = [
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: ''),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::MessageStart,
        ),
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: 'Hello'),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::TextDelta,
        ),
    ];

    $result = new \Cortex\LLM\Data\ChatStreamResult(
        new \ArrayIterator($chunks),
    );

    $closure = $this->stream->streamResponse($result);

    expect($closure)->toBeInstanceOf(\Closure::class);

    // Note: We cannot reliably test the actual output here because flush()
    // bypasses output buffering. The closure invocation is sufficient to
    // verify it works without errors.
    ob_start();
    try {
        $closure();
    } finally {
        ob_end_clean();
    }
})->group('stream');

it('handles multiple tool calls in a single chunk', function () {
    $toolCall1 = new ToolCall(
        id: 'call_1',
        function: new FunctionCall('tool_one', ['arg' => 'value1']),
    );
    $toolCall2 = new ToolCall(
        id: 'call_2',
        function: new FunctionCall('tool_two', ['arg' => 'value2']),
    );

    $toolCalls = new ToolCallCollection([$toolCall1, $toolCall2]);

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: '', toolCalls: $toolCalls),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolInputEnd,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('toolCalls')
        ->and($payload['toolCalls'])->toHaveCount(2)
        ->and($payload['toolCalls'][0]['id'])->toBe('call_1')
        ->and($payload['toolCalls'][1]['id'])->toBe('call_2');
});

it('includes finish reason stop correctly', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::Stop,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'stop');
});

it('includes finish reason length correctly', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::Length,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'length');
});

it('includes finish reason tool_calls correctly', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::ToolCalls,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'tool_calls');
});

it('includes finish reason content_filter correctly', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::ContentFilter,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'content_filter');
});

it('handles unknown chunk types by using the enum value', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::Done,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'done');
});

it('only includes messageId for MessageStart events', function () {
    $startChunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageStart,
    );

    $deltaChunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'text'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $startPayload = $this->stream->mapChunkToPayload($startChunk);
    $deltaPayload = $this->stream->mapChunkToPayload($deltaChunk);

    expect($startPayload)->toHaveKey('messageId', 'msg_123')
        ->and($deltaPayload)->not->toHaveKey('messageId');
});

