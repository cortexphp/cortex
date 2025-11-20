<?php

declare(strict_types=1);

use Cortex\LLM\AbstractLLM;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Contracts\Message;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;

it('interleaves stream buffer items with chat stream result', function (): void {
    // Setup
    $config = new RuntimeConfig();

    // Push initial item
    $config->stream->push('start');

    // Mock LLM
    $llm = new class ('test-model', ModelProvider::OpenAI) extends AbstractLLM {
        public function invoke(
            MessageCollection|Message|array|string $messages,
            array $additionalParameters = [],
        ): ChatStreamResult {
            return new ChatStreamResult(function () {
                yield new ChatGenerationChunk(
                    id: '1',
                    message: new AssistantMessage('A'),
                    createdAt: new DateTimeImmutable(),
                    type: ChunkType::TextDelta,
                    contentSoFar: 'A',
                );

                yield new ChatGenerationChunk(
                    id: '2',
                    message: new AssistantMessage('B'),
                    createdAt: new DateTimeImmutable(),
                    type: ChunkType::TextDelta,
                    contentSoFar: 'B',
                );
            });
        }
    };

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
    expect($items[1]->contentSoFar)->toBe('A');

    expect($items[2])->toBe('mid-A');

    expect($items[3])->toBeInstanceOf(ChatGenerationChunk::class);
    expect($items[3]->contentSoFar)->toBe('B');

    expect($items[4])->toBe('mid-B');
});

it('handles buffer items pushed after stream completion', function (): void {
    $config = new RuntimeConfig();
    $config->stream->push('only-item');

    $llm = new class ('test-model', ModelProvider::OpenAI) extends AbstractLLM {
        public function invoke(
            MessageCollection|Message|array|string $messages,
            array $additionalParameters = [],
        ): ChatStreamResult {
            return new ChatStreamResult(function () {
                if (false) {
                    yield;
                }
            });
        }
    };

    $next = fn($p, $c) => $p;

    $result = $llm->handlePipeable('input', $config, $next);

    $items = iterator_to_array($result);

    expect($items)->toHaveCount(1);
    expect($items[0])->toBe('only-item');
});
