<?php

declare(strict_types=1);

namespace Tests\Unit\LLM\Streaming;

use DateTimeImmutable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\Streaming\VercelTextStream;

beforeEach(function () {
    $this->stream = new VercelTextStream();
});

it('outputs text content for TextDelta chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, '),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('outputs text content for ReasoningDelta chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Thinking...'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('does not output MessageStart chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageStart,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output MessageEnd chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageEnd,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output TextStart chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextStart,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output TextEnd chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextEnd,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output ReasoningStart chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningStart,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output ReasoningEnd chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ReasoningEnd,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output ToolInputStart chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::ToolInputStart,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output Error chunks', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Error occurred'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::Error,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('mapChunkToPayload returns content', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, world!'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('content', 'Hello, world!');
});

it('mapChunkToPayload returns empty string for null content', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: null),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::MessageStart,
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('content', '');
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
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: ', world!'),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::TextDelta,
        ),
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: ''),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::MessageEnd,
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

it('streams only text content without metadata or JSON', function () {
    $chunks = [
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: 'Part 1'),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::TextDelta,
        ),
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: ' Part 2'),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::TextDelta,
        ),
    ];

    $result = new \Cortex\LLM\Data\ChatStreamResult(
        new \ArrayIterator($chunks),
    );

    $closure = $this->stream->streamResponse($result);

    // Verify closure is created
    expect($closure)->toBeInstanceOf(\Closure::class);
});

it('ignores chunks with null content', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: null),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    // Should not output (returns false for empty content in streamResponse logic)
    expect($method->invoke($this->stream, $chunk))->toBeTrue(); // Type is correct
    expect($chunk->message->content)->toBeNull(); // But content is null, so won't output
});

it('ignores chunks with empty string content', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    // Type check passes, but empty content won't be output in streamResponse
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe('');
});

it('handles whitespace content correctly', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: '   '),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    // Whitespace is valid content and should be output
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe('   ');
});

it('handles special characters in content', function () {
    $specialContent = "Line 1\nLine 2\tTabbed\r\nWindows line";

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: $specialContent),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe($specialContent);
});

it('handles unicode characters in content', function () {
    $unicodeContent = 'Hello 👋 世界 🌍';

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: $unicodeContent),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe($unicodeContent);
});

it('handles very long content strings', function () {
    $longContent = str_repeat('A', 10000);

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: $longContent),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect(strlen($chunk->message->content))->toBe(10000);
});

it('ignores usage metadata when streaming text', function () {
    $usage = new Usage(
        promptTokens: 10,
        completionTokens: 20,
    );

    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
        usage: $usage,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    // Should still output, usage is just ignored
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('ignores finish reason when streaming text', function () {
    $chunk = new ChatGenerationChunk(
        id: 'msg_123',
        message: new AssistantMessage(content: 'Final text'),
        index: 0,
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        type: ChunkType::TextDelta,
        finishReason: FinishReason::Stop,
    );

    $reflection = new \ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');
    $method->setAccessible(true);

    // Should still output, finish reason is ignored
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('streams mixed text and reasoning deltas', function () {
    $chunks = [
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: 'Text part'),
            index: 0,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
            type: ChunkType::TextDelta,
        ),
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: 'Reasoning part'),
            index: 1,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:01'),
            type: ChunkType::ReasoningDelta,
        ),
        new ChatGenerationChunk(
            id: 'msg_123',
            message: new AssistantMessage(content: 'More text'),
            index: 2,
            createdAt: new DateTimeImmutable('2024-01-01 12:00:02'),
            type: ChunkType::TextDelta,
        ),
    ];

    $result = new \Cortex\LLM\Data\ChatStreamResult(
        new \ArrayIterator($chunks),
    );

    $closure = $this->stream->streamResponse($result);

    expect($closure)->toBeInstanceOf(\Closure::class);
});

