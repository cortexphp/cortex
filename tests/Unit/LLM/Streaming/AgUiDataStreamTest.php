<?php

declare(strict_types=1);

namespace Tests\Unit\LLM\Streaming;

use DateTimeImmutable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Streaming\AgUiDataStream;

beforeEach(function () {
    $this->stream = new AgUiDataStream();
});

it('maps MessageStart chunk to RunStarted and TextMessageStart events', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('type', 'RunStarted')
        ->and($payload)->toHaveKey('runId')
        ->and($payload)->toHaveKey('threadId')
        ->and($payload)->toHaveKey('timestamp');
});

it('maps TextDelta chunk to TextMessageContent event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, '),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'TextMessageContent')
        ->and($events[0])->toHaveKey('delta', 'Hello, ')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps TextEnd chunk to TextMessageEnd event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextEnd,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'TextMessageEnd')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps ReasoningStart chunk to ReasoningStart event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningStart,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'ReasoningStart')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps ReasoningDelta chunk to ReasoningMessageContent event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Thinking...'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'ReasoningMessageContent')
        ->and($events[0])->toHaveKey('delta', 'Thinking...')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps ReasoningEnd chunk to ReasoningEnd event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningEnd,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'ReasoningEnd')
        ->and($events[0])->toHaveKey('messageId')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps StepStart chunk to StepStarted event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 1,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::StepStart,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'StepStarted')
        ->and($events[0])->toHaveKey('stepName', 'step_1')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps StepEnd chunk to StepFinished event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 1,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::StepEnd,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'StepFinished')
        ->and($events[0])->toHaveKey('stepName', 'step_1')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps Error chunk to RunError event', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Something went wrong'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::Error,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKey('type', 'RunError')
        ->and($events[0])->toHaveKey('message', 'Something went wrong')
        ->and($events[0])->toHaveKey('timestamp');
});

it('maps MessageEnd final chunk to TextMessageEnd and RunFinished events', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::Stop,
        isFinal: true,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);

    // Simulate that message was started
    $messageStartedProperty = $reflection->getProperty('messageStarted');
    $messageStartedProperty->setAccessible(true);
    $messageStartedProperty->setValue($this->stream, true);

    $runStartedProperty = $reflection->getProperty('runStarted');
    $runStartedProperty->setAccessible(true);
    $runStartedProperty->setValue($this->stream, true);

    $currentMessageIdProperty = $reflection->getProperty('currentMessageId');
    $currentMessageIdProperty->setAccessible(true);
    $currentMessageIdProperty->setValue($this->stream, 'msg_123');

    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toHaveCount(2)
        ->and($events[0])->toHaveKey('type', 'TextMessageEnd')
        ->and($events[1])->toHaveKey('type', 'RunFinished')
        ->and($events[1])->toHaveKey('runId')
        ->and($events[1])->toHaveKey('threadId');
});

it('includes usage information in RunFinished result when available', function () {
    $usage = new \Cortex\LLM\Data\Usage(
        promptTokens: 10,
        completionTokens: 20,
    );

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
        finishReason: FinishReason::Stop,
        usage: $usage,
        isFinal: true,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);

    // Simulate that run was started
    $runStartedProperty = $reflection->getProperty('runStarted');
    $runStartedProperty->setAccessible(true);
    $runStartedProperty->setValue($this->stream, true);

    $events = $method->invoke($this->stream, $chunk);

    $runFinishedEvent = collect($events)->firstWhere('type', 'RunFinished');

    expect($runFinishedEvent)->toHaveKey('result')
        ->and($runFinishedEvent['result'])->toHaveKey('usage');
});

it('does not emit text content events for empty deltas', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('mapChunkToEvents');
    $method->setAccessible(true);
    $events = $method->invoke($this->stream, $chunk);

    expect($events)->toBeEmpty();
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

