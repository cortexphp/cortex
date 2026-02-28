<?php

declare(strict_types=1);

use Cortex\Pipeline\RuntimeConfig;
use Saloon\Http\Faking\MockResponse;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\SDK\Anthropic\Requests\CreateMessage;

it('interleaves stream buffer items with chat stream result', function (): void {
    // Setup
    $config = new RuntimeConfig();

    // Push initial item
    $config->stream->push('start');

    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
    ])->withStreaming();

    // Next closure (simulating next stage in pipeline that pushes to buffer)
    $next = function (mixed $payload, RuntimeConfig $config): mixed {
        if ($payload instanceof ChatGenerationChunk) {
            // Push item during stream
            $textSoFar = $payload->textSoFar() ?? '';
            $config->stream->push('mid-' . $textSoFar);
        }

        return $payload;
    };

    // Execute
    $result = $llm->handlePipeable('input', $config, $next);

    $items = iterator_to_array($result, false);

    // Expected sequence based on fixture:
    // 1. Buffer drain: 'start'
    // 2. MessageStart chunk (no text)
    // 3. Buffer drain: 'mid-' (empty string from MessageStart)
    // 4. TextStart chunk (no text)
    // 5. Buffer drain: 'mid-' (empty string from TextStart)
    // 6. TextDelta chunk: "Hello! I'm doing well, thank"
    // 7. Buffer drain: 'mid-Hello! I'm doing well, thank'
    // 8. TextDelta chunk: "Hello! I'm doing well, thank you for asking. How"
    // 9. Buffer drain: 'mid-Hello! I'm doing well, thank you for asking. How'
    // 10. TextDelta chunk: "Hello! I'm doing well, thank you for asking. How are you doing today? Is"
    // 11. Buffer drain: 'mid-Hello! I'm doing well, thank you for asking. How are you doing today? Is'
    // 12. TextDelta chunk: "Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?"
    // 13. Buffer drain: 'mid-Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?'
    // 14. TextEnd chunk (full text)
    // 15. Buffer drain: 'mid-Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?'
    // 16. MessageEnd chunk (full text)
    // 17. Buffer drain: 'mid-Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?'
    // 18. Final buffer drain (empty)

    expect($items)->toHaveCount(17);

    expect($items[0])->toBe('start');

    // First chunk is MessageStart (no text)
    expect($items[1])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[1]->textSoFar())->toBeNull();

    // Buffer item from MessageStart (empty text)
    expect($items[2])->toBe('mid-');

    // Second chunk is TextStart (no text yet)
    expect($items[3])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[3]->textSoFar())->toBe('');

    // Buffer item from TextStart (empty text)
    expect($items[4])->toBe('mid-');

    // Third chunk is first TextDelta
    expect($items[5])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[5]->textSoFar())->toBe("Hello! I'm doing well, thank");

    // Buffer item from first TextDelta
    expect($items[6])->toBe("mid-Hello! I'm doing well, thank");

    // Fourth chunk is second TextDelta
    expect($items[7])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[7]->textSoFar())->toBe("Hello! I'm doing well, thank you for asking. How");

    // Buffer item from second TextDelta
    expect($items[8])->toBe("mid-Hello! I'm doing well, thank you for asking. How");
});

it('handles buffer items pushed after stream completion', function (): void {
    $config = new RuntimeConfig();

    // Use AnthropicChat with MapStreamResponse - it will handle buffer draining
    $llm = AnthropicChat::fake([
        CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
    ])->withStreaming();

    // Push item to buffer AFTER the stream completes (during iteration, after last chunk)
    $next = function (mixed $payload, RuntimeConfig $config): mixed {
        if ($payload instanceof ChatGenerationChunk && $payload->isFinal) {
            // Push item after the final chunk (stream completion)
            $config->stream->push('after-completion');
        }

        return $payload;
    };

    $result = $llm->handlePipeable('input', $config, $next);

    $items = iterator_to_array($result, false);

    // MapStreamResponse drains buffer:
    // 1. At the start (empty, doesn't yield anything)
    // 2. Yields chunks from the stream
    // 3. After stream completes, drains buffer (yields items pushed during chunk processing)
    // The final chunk has isFinal=true when it contains usage information (MessageEnd chunk)
    // The buffer item 'after-completion' is pushed when processing the final chunk,
    // then drained after the stream completes

    // Find the final chunk and buffer item
    $finalChunk = null;
    $bufferItem = null;

    foreach ($items as $item) {
        if ($item instanceof ChatGenerationChunk && $item->isFinal) {
            $finalChunk = $item;
        } elseif ($item === 'after-completion') {
            $bufferItem = $item;
        }
    }

    expect($finalChunk)->not->toBeNull('Expected to find final chunk');
    expect($finalChunk->isFinal)->toBeTrue();
    expect($bufferItem)->toBe('after-completion');
});
