<?php

declare(strict_types=1);

namespace Tests\Unit\LLM\Streaming;

use Closure;
use ArrayIterator;
use ReflectionClass;
use DateTimeImmutable;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Streaming\AgUiDataStream;
use Cortex\LLM\Data\Messages\AssistantMessage;

beforeEach(function (): void {
    $this->stream = new AgUiDataStream();
});

it('maps MessageStart chunk to RunStarted and TextMessageStart events', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'RunStarted')
        ->and($payload)->toHaveKey('runId')
        ->and($payload)->toHaveKey('threadId')
        ->and($payload)->toHaveKey('timestamp');
});

it('maps TextDelta chunk to TextMessageContent event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, '),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'TextMessageContent')
        ->and($events[0])->toHaveKey('delta', 'Hello, ')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps TextEnd chunk to TextMessageEnd event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'TextMessageEnd')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps ReasoningStart chunk to ReasoningStart event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'ReasoningStart')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps ReasoningDelta chunk to ReasoningMessageContent event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Thinking...'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'ReasoningMessageContent')
        ->and($events[0])->toHaveKey('delta', 'Thinking...')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps ReasoningEnd chunk to ReasoningEnd event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'ReasoningEnd')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps StepStart chunk to StepStarted event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::StepStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'StepStarted')
        ->and($events[0])->toHaveKey('stepName', 'step_msg_123')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps StepEnd chunk to StepFinished event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::StepEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'StepFinished')
        ->and($events[0])->toHaveKey('stepName', 'step_msg_123')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps Error chunk to RunError event', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::Error,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Something went wrong'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'RunError')
        ->and($events[0])->toHaveKey('message', 'Something went wrong')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps MessageEnd final chunk to TextMessageEnd and RunFinished events', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::Stop,
        isFinal: true,
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    // Simulate that message was started
    $messageStartedProperty = $reflection->getProperty('messageStarted');
    $messageStartedProperty->setValue($this->stream, true);

    $runStartedProperty = $reflection->getProperty('runStarted');
    $runStartedProperty->setValue($this->stream, true);

    $currentMessageIdProperty = $reflection->getProperty('currentMessageId');
    $currentMessageIdProperty->setValue($this->stream, 'msg_123');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(2)
        ->and($events[0])->toHaveKey('type', 'TextMessageEnd')
        ->and($events[1])->toHaveKey('type', 'RunFinished')
        ->and($events[1])->toHaveKey('runId')
        ->and($events[1])->toHaveKey('threadId');
});

it('includes usage information in RunFinished result when available', function (): void {
    $usage = new Usage(
        promptTokens: 10,
        completionTokens: 20,
    );

    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::Stop,
        usage: $usage,
        isFinal: true,
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    // Simulate that run was started
    $runStartedProperty = $reflection->getProperty('runStarted');
    $runStartedProperty->setValue($this->stream, true);

    $events = $method->invoke($this->stream, $chunk);

    $runFinishedEvent = collect($events)->firstWhere('type', 'RunFinished');

    expect($runFinishedEvent)->toHaveKey('result')
        ->and($runFinishedEvent['result'])->toHaveKey('usage');
});

it('does not emit text content events for empty deltas', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toBeEmpty();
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
