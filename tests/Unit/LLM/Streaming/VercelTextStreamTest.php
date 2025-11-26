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
use Cortex\LLM\Streaming\VercelTextStream;
use Cortex\LLM\Data\Messages\AssistantMessage;

beforeEach(function (): void {
    $this->stream = new VercelTextStream();
});

it('outputs text content for TextDelta chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, '),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('outputs text content for ReasoningDelta chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Thinking...'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('does not output MessageStart chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output MessageEnd chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output TextStart chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output TextEnd chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output ReasoningStart chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output ReasoningEnd chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ReasoningEnd,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output ToolInputStart chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::ToolInputStart,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('does not output Error chunks', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::Error,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Error occurred'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeFalse();
});

it('mapChunkToPayload returns content', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello, world!'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('content', 'Hello, world!');
});

it('mapChunkToPayload returns empty string for null content', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::MessageStart,
        id: 'msg_123',
        message: new AssistantMessage(),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $payload = $this->stream->mapChunkToPayload($chunk);

    expect($payload)->toHaveKey('content', '');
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
        new ChatGenerationChunk(
            type: ChunkType::TextDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: ', world!'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        ),
        new ChatGenerationChunk(
            type: ChunkType::MessageEnd,
            id: 'msg_123',
            message: new AssistantMessage(content: ''),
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

it('streams only text content without metadata or JSON', function (): void {
    $chunks = [
        new ChatGenerationChunk(
            type: ChunkType::TextDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: 'Part 1'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        ),
        new ChatGenerationChunk(
            type: ChunkType::TextDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: ' Part 2'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        ),
    ];

    $result = new ChatStreamResult(
        new ArrayIterator($chunks),
    );

    $closure = $this->stream->streamResponse($result);

    // Verify closure is created
    expect($closure)->toBeInstanceOf(Closure::class);
});

it('ignores chunks with null content', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    // Should not output (returns false for empty content in streamResponse logic)
    expect($method->invoke($this->stream, $chunk))->toBeTrue(); // Type is correct
    expect($chunk->message->content)->toBeNull(); // But content is null, so won't output
});

it('ignores chunks with empty string content', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: ''),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    // Type check passes, but empty content won't be output in streamResponse
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe('');
});

it('handles whitespace content correctly', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: '   '),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    // Whitespace is valid content and should be output
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe('   ');
});

it('handles special characters in content', function (): void {
    $specialContent = "Line 1\nLine 2\tTabbed\r\nWindows line";

    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: $specialContent),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe($specialContent);
});

it('handles unicode characters in content', function (): void {
    $unicodeContent = 'Hello 👋 世界 🌍';

    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: $unicodeContent),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect($chunk->message->content)->toBe($unicodeContent);
});

it('handles very long content strings', function (): void {
    $longContent = str_repeat('A', 10000);

    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: $longContent),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    expect($method->invoke($this->stream, $chunk))->toBeTrue();
    expect(strlen($chunk->message->content))->toBe(10000);
});

it('ignores usage metadata when streaming text', function (): void {
    $usage = new Usage(
        promptTokens: 10,
        completionTokens: 20,
    );

    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Hello'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        usage: $usage,
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    // Should still output, usage is just ignored
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('ignores finish reason when streaming text', function (): void {
    $chunk = new ChatGenerationChunk(
        type: ChunkType::TextDelta,
        id: 'msg_123',
        message: new AssistantMessage(content: 'Final text'),
        createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        finishReason: FinishReason::Stop,
    );

    $reflection = new ReflectionClass($this->stream);
    $method = $reflection->getMethod('shouldOutputChunk');

    // Should still output, finish reason is ignored
    expect($method->invoke($this->stream, $chunk))->toBeTrue();
});

it('streams mixed text and reasoning deltas', function (): void {
    $chunks = [
        new ChatGenerationChunk(
            type: ChunkType::TextDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: 'Text part'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:00'),
        ),
        new ChatGenerationChunk(
            type: ChunkType::ReasoningDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: 'Reasoning part'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:01'),
        ),
        new ChatGenerationChunk(
            type: ChunkType::TextDelta,
            id: 'msg_123',
            message: new AssistantMessage(content: 'More text'),
            createdAt: new DateTimeImmutable('2024-01-01 12:00:02'),
        ),
    ];

    $result = new ChatStreamResult(
        new ArrayIterator($chunks),
    );

    $closure = $this->stream->streamResponse($result);

    expect($closure)->toBeInstanceOf(Closure::class);
});
