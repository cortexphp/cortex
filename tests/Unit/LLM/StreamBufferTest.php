<?php

declare(strict_types=1);

use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use OpenAI\Responses\Chat\CreateStreamedResponse;

it('interleaves stream buffer items with chat stream result', function (): void {
    // Setup
    $config = new RuntimeConfig();

    // Push initial item
    $config->stream->push('start');

    // Create a minimal stream response file for our test chunks
    $streamContent = "data: {\"id\":\"chatcmpl-1\",\"object\":\"chat.completion.chunk\",\"created\":1234567890,\"model\":\"gpt-4\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"A\"},\"finish_reason\":null}]}\n\n";
    $streamContent .= "data: {\"id\":\"chatcmpl-1\",\"object\":\"chat.completion.chunk\",\"created\":1234567890,\"model\":\"gpt-4\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"B\"},\"finish_reason\":\"stop\"}],\"usage\":{\"prompt_tokens\":10,\"completion_tokens\":2,\"total_tokens\":12}}\n\n";
    $streamContent .= "data: [DONE]\n\n";

    $streamHandle = fopen('php://memory', 'r+');
    fwrite($streamHandle, $streamContent);
    rewind($streamHandle);

    // Use real OpenAIChat with MapsStreamResponse - it will handle buffer draining
    $llm = OpenAIChat::fake([
        CreateStreamedResponse::fake($streamHandle),
    ]);
    $llm->withStreaming();

    // Next closure (simulating next stage in pipeline that pushes to buffer)
    $next = function (mixed $payload, RuntimeConfig $config): mixed {
        if ($payload instanceof ChatGenerationChunk) {
            // Push item during stream
            $config->stream->push('mid-' . $payload->contentSoFar);
        }

        return $payload;
    };

    // Execute
    $result = $llm->handlePipeable('input', $config, $next);

    // Collect results
    $items = [];
    foreach ($result as $item) {
        $items[] = $item;
    }

    expect($items)->toHaveCount(5);

    expect($items[0])->toBe('start');

    expect($items[1])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[1]->contentSoFar)->toBe('A'); // First chunk has contentSoFar = 'A'

    expect($items[2])->toBe('mid-A');

    expect($items[3])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[3]->contentSoFar)->toBe('AB'); // Second chunk accumulates: 'A' + 'B' = 'AB'

    expect($items[4])->toBe('mid-AB'); // Buffer item uses contentSoFar from the chunk ('AB')
});

it('handles buffer items pushed after stream completion', function (): void {
    $config = new RuntimeConfig();

    // Create a stream response with one chunk
    $streamContent = "data: {\"id\":\"chatcmpl-1\",\"object\":\"chat.completion.chunk\",\"created\":1234567890,\"model\":\"gpt-4\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"Hello\"},\"finish_reason\":\"stop\"}],\"usage\":{\"prompt_tokens\":10,\"completion_tokens\":1,\"total_tokens\":11}}\n\n";
    $streamContent .= "data: [DONE]\n\n";

    $streamHandle = fopen('php://memory', 'r+');
    fwrite($streamHandle, $streamContent);
    rewind($streamHandle);

    // Use real OpenAIChat with MapsStreamResponse - it will handle buffer draining
    $llm = OpenAIChat::fake([
        CreateStreamedResponse::fake($streamHandle),
    ]);
    $llm->withStreaming();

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

    // MapsStreamResponse drains buffer after stream completes (line 179-181)
    // So items pushed after the final chunk should be drained and yielded
    expect($items)->toHaveCount(2);
    expect($items[0])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[0]->isFinal)->toBeTrue(); // Final chunk
    expect($items[1])->toBe('after-completion'); // Buffer item drained after stream completion
});
