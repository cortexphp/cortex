<?php

declare(strict_types=1);

namespace Tests\Unit\LLM\Streaming;

use Closure;
use ArrayIterator;
use DateTimeImmutable;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Streaming\VercelDataStream;
use Cortex\LLM\Data\Messages\AssistantMessage;

beforeEach(function (): void {
    $this->stream = new VercelDataStream();
});

it('maps MessageStart chunk to start type with messageId', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'start')
        ->and($payload)->toHaveKey('messageId', 'msg_123');
});

it('maps MessageEnd chunk to finish type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'finish');
});

it('maps TextStart chunk to text-start type with id', function (): void {
    $metadata = new ResponseMetadata(
        id: 'resp_456',
        model: 'gpt-4',
        provider: ModelProvider::OpenAI,
    );
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextStart,
        id: 'msg_123',
        message: new AssistantMessage(content: '', metadata: $metadata),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'text-start')
        ->and($payload)->toHaveKey('id', 'resp_456');
});

it('maps TextDelta chunk to text-delta type with delta and id', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, '),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'text-delta')
        ->and($payload)->toHaveKey('delta', 'Hello, ')
        ->and($payload)->toHaveKey('id', 'msg_123')
        ->and($payload)->not->toHaveKey('content');
});

it('maps TextEnd chunk to text-end type with id', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'text-end')
        ->and($payload)->toHaveKey('id', 'msg_123');
});

it('maps ReasoningStart chunk to reasoning-start type with id', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'reasoning-start')
        ->and($payload)->toHaveKey('id', 'msg_123');
});

it('maps ReasoningDelta chunk to reasoning-delta type with delta', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Thinking step 1...'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'reasoning-delta')
        ->and($payload)->toHaveKey('delta', 'Thinking step 1...')
        ->and($payload)->toHaveKey('id', 'msg_123')
        ->and($payload)->not->toHaveKey('content');
});

it('maps ReasoningEnd chunk to reasoning-end type with id', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'reasoning-end')
        ->and($payload)->toHaveKey('id', 'msg_123');
});

it('maps ToolInputStart chunk to tool-input-start type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolInputStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-input-start');
});

it('maps ToolInputDelta chunk to tool-input-delta type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolInputDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-input-delta');
});

it('maps ToolInputEnd chunk to tool-input-available type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolInputEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-input-available');
});

it('maps ToolOutputEnd chunk to tool-output-available type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolOutputEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'tool-output-available');
});

it('maps StepStart chunk to start-step type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::StepStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'start-step');
});

it('maps StepEnd chunk to finish-step type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::StepEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'finish-step');
});

it('maps Error chunk to error type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::Error,
        id: 'msg_123',
        message: new AssistantMessage(content: 'An error occurred'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'error')
        ->and($payload)->toHaveKey('content', 'An error occurred');
});

it('maps SourceDocument chunk to source-document type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::SourceDocument,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'source-document');
});

it('maps File chunk to file type', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::File,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'file');
});

it('includes tool calls in payload when present', function (): void {
    $toolCall = new ToolCall(
        id: 'call_123',
        function: new FunctionCall(
            name: 'get_weather',
            arguments: [
                'city' => 'San Francisco',
            ],
        ),
    );

    $toolCalls = new ToolCallCollection([$toolCall]);

    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolInputEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: '', toolCalls: $toolCalls),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('toolCalls')
        ->and($payload['toolCalls'])->toBeArray()
        ->and($payload['toolCalls'])->toHaveCount(1)
        ->and($payload['toolCalls'][0])->toHaveKey('id', 'call_123')
        ->and($payload['toolCalls'][0])->toHaveKey('function');
});

it('includes usage information when available', function (): void {
    $usage = new Usage(
        promptTokens: 10,
        completionTokens: 20,
    );

    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        usage: $usage,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('usage')
        ->and($payload['usage'])->toHaveKey('prompt_tokens', 10)
        ->and($payload['usage'])->toHaveKey('completion_tokens', 20)
        ->and($payload['usage'])->toHaveKey('total_tokens', 30);
});

it('includes finish reason for final chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::Stop,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'stop');
});

it('does not include finish reason for non-final chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: null,
        isFinal: false,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->not->toHaveKey('finishReason');
});

it('uses metadata id over chunk id for text blocks when available', function (): void {
    $metadata = new ResponseMetadata(
        id: 'resp_meta_id',
        model: 'gpt-4',
        provider: ModelProvider::OpenAI,
    );
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_chunk_id',
        message: new AssistantMessage(content: 'test', metadata: $metadata),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('id', 'resp_meta_id');
});

it('falls back to chunk id when metadata id is not available', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_chunk_id',
        message: new AssistantMessage(content: 'test'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('id', 'msg_chunk_id');
});

it('does not add content key when delta is present', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('delta', 'Hello')
        ->and($payload)->not->toHaveKey('content');
});

it('adds content key when delta is not present and content is available', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Full message'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('content', 'Full message')
        ->and($payload)->not->toHaveKey('delta');
});

it('does not add content or delta when content is null', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageStart,
        id: 'msg_123',
        message: new AssistantMessage(),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->not->toHaveKey('content')
        ->and($payload)->not->toHaveKey('delta');
});

it('returns streamResponse closure that can be invoked', function (): void {
    $chunks = [
        new ChatGenerationChunk(
            type: ChunkType::MessageStart,
            id: 'msg_123',
            message: new AssistantMessage(content: ''),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        ),
        new ChatGenerationChunk(
            type: ChunkType::TextDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: 'Hello'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        ),
    ];

    $result = new ChatStreamResult(
        new ArrayIterator($chunks),
    );

    $closure = $this->stream->streamResponse($result);

    expect($closure)->toBeInstanceOf(Closure::class);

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

it('handles multiple tool calls in a single chunk', function (): void {
    $toolCall1 = new ToolCall(
        id: 'call_1',
        function: new FunctionCall('tool_one', [
            'arg' => 'value1',
        ]),
    );
    $toolCall2 = new ToolCall(
        id: 'call_2',
        function: new FunctionCall('tool_two', [
            'arg' => 'value2',
        ]),
    );

    $toolCalls = new ToolCallCollection([$toolCall1, $toolCall2]);

    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolInputEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: '', toolCalls: $toolCalls),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('toolCalls')
        ->and($payload['toolCalls'])->toHaveCount(2)
        ->and($payload['toolCalls'][0]['id'])->toBe('call_1')
        ->and($payload['toolCalls'][1]['id'])->toBe('call_2');
});

it('includes finish reason stop correctly', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::Stop,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'stop');
});

it('includes finish reason length correctly', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::Length,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'length');
});

it('includes finish reason tool_calls correctly', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::ToolCalls,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'tool_calls');
});

it('includes finish reason content_filter correctly', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::ContentFilter,
        isFinal: true,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('finishReason', 'content_filter');
});

it('handles unknown chunk types by using the enum value', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::Done,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'done');
});

it('only includes messageId for MessageStart events', function (): void {
    $startChunk = new ChatGenerationChunk(
        type: ChunkType::MessageStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $deltaChunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'text'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $startPayload = $this->stream->mapChunkToPayload($startChunk);
    $deltaPayload = $this->stream->mapChunkToPayload($deltaChunk);

    expect($startPayload)->toHaveKey('messageId', 'msg_123')
        ->and($deltaPayload)->not->toHaveKey('messageId');
});
