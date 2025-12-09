<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Pipeline;

use Exception;
use Cortex\Pipeline\Context;
use Cortex\LLM\Contracts\LLM;
use Cortex\Pipeline\Metadata;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Drivers\FakeChat;
use Cortex\Pipeline\StreamBuffer;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\LLM\Data\Messages\AssistantMessage;

test('RuntimeConfig constructor initializes with default values', function (): void {
    $config = new RuntimeConfig();

    expect($config->context)->toBeInstanceOf(Context::class)
        ->and($config->metadata)->toBeInstanceOf(Metadata::class)
        ->and($config->stream)->toBeInstanceOf(StreamBuffer::class)
        ->and($config->exception)->toBeNull()
        ->and($config->storeFactory)->toBeNull()
        ->and($config->streaming)->toBeFalse()
        ->and($config->runId)->toBeString()
        ->and($config->threadId)->toBeString()
        ->and(strlen($config->runId))->toBeGreaterThan(0)
        ->and(strlen($config->threadId))->toBeGreaterThan(0);
});

test('RuntimeConfig constructor accepts custom threadId', function (): void {
    $customThreadId = 'custom-thread-123';
    $config = new RuntimeConfig(threadId: $customThreadId);

    expect($config->threadId)->toBe($customThreadId)
        ->and($config->runId)->toBeString()
        ->and($config->runId)->not->toBe($customThreadId); // runId should still be auto-generated
});

test('RuntimeConfig constructor accepts custom context metadata and stream', function (): void {
    $context = new Context([
        'custom' => 'value',
    ]);
    $metadata = new Metadata([
        'key' => 'data',
    ]);
    $stream = new StreamBuffer();

    $config = new RuntimeConfig(
        context: $context,
        metadata: $metadata,
        stream: $stream,
    );

    expect($config->context)->toBe($context)
        ->and($config->metadata)->toBe($metadata)
        ->and($config->stream)->toBe($stream)
        ->and($config->context->get('custom'))->toBe('value')
        ->and($config->metadata->get('key'))->toBe('data');
});

test('RuntimeConfig generates unique runId for each instance', function (): void {
    $config1 = new RuntimeConfig();
    $config2 = new RuntimeConfig();

    expect($config1->runId)->not->toBe($config2->runId);
});

test('RuntimeConfig generates unique threadId when not provided', function (): void {
    $config1 = new RuntimeConfig();
    $config2 = new RuntimeConfig();

    expect($config1->threadId)->not->toBe($config2->threadId);
});

test('RuntimeConfig setStreaming sets streaming flag', function (): void {
    $config = new RuntimeConfig();

    expect($config->streaming)->toBeFalse();

    $result = $config->setStreaming(true);

    expect($result)->toBe($config) // Should return self
        ->and($config->streaming)->toBeTrue();

    $config->setStreaming(false);

    expect($config->streaming)->toBeFalse();
});

test('RuntimeConfig setStreaming defaults to true', function (): void {
    $config = new RuntimeConfig();

    $config->setStreaming();

    expect($config->streaming)->toBeTrue();
});

test('RuntimeConfig setException sets exception', function (): void {
    $config = new RuntimeConfig();
    $exception = new Exception('Test error');

    expect($config->exception)->toBeNull();

    $result = $config->setException($exception);

    expect($result)->toBe($config) // Should return self
        ->and($config->exception)->toBe($exception)
        ->and($config->exception->getMessage())->toBe('Test error');
});

test('RuntimeConfig toArray returns array representation', function (): void {
    $threadId = 'test-thread-123';
    $config = new RuntimeConfig(threadId: $threadId);
    $config->context->set('test_key', 'test_value');
    $config->metadata->set('meta_key', 'meta_value');

    $array = $config->toArray();

    expect($array)->toBeArray()
        ->and($array)->toHaveKeys(['run_id', 'thread_id', 'context', 'metadata'])
        ->and($array['thread_id'])->toBe($threadId)
        ->and($array['run_id'])->toBe($config->runId)
        ->and($array['context'])->toBeArray()
        ->and($array['metadata'])->toBeArray();
});

test('RuntimeConfig onStreamChunk registers event listener', function (): void {
    $config = new RuntimeConfig();
    $called = false;

    $listener = function (RuntimeConfigStreamChunk $event) use (&$called): void {
        $called = true;
    };

    $result = $config->onStreamChunk($listener);

    expect($result)->toBe($config); // Should return self

    // Trigger the event
    $chunk = new ChatGenerationChunk(ChunkType::TextDelta, message: new AssistantMessage('test'));
    $config->dispatchEvent(new RuntimeConfigStreamChunk($config, $chunk));

    expect($called)->toBeTrue();
});

test('RuntimeConfig onStreamChunk with once flag prevents duplicate listeners', function (): void {
    $config = new RuntimeConfig();
    $callCount = 0;

    $listener = function (RuntimeConfigStreamChunk $event) use (&$callCount): void {
        $callCount++;
    };

    // Register listener with once flag
    $config->onStreamChunk($listener, once: true);

    // Try to register the same listener again - should be prevented
    $config->onStreamChunk($listener, once: true);

    // Trigger the event
    $chunk = new ChatGenerationChunk(ChunkType::TextDelta, message: new AssistantMessage('test'));
    $config->dispatchEvent(new RuntimeConfigStreamChunk($config, $chunk));

    // Listener should be called once (not twice, since duplicate was prevented)
    expect($callCount)->toBe(1);
});

test('RuntimeConfig pushChunkWhenStreaming pushes chunk when streaming is enabled', function (): void {
    $config = new RuntimeConfig();
    $config->setStreaming(true);

    $chunk = new ChatGenerationChunk(ChunkType::TextDelta, message: new AssistantMessage('test'));
    $callbackCalled = false;

    $result = $config->pushChunkWhenStreaming($chunk, function () use (&$callbackCalled): void {
        $callbackCalled = true;
    });

    $drained = $config->stream->drain();

    expect($result)->toBe($config) // Should return self
        ->and($drained)->toHaveCount(1)
        ->and($drained[0])->toBe($chunk)
        ->and($callbackCalled)->toBeFalse(); // Callback should not be called when streaming
});

test('RuntimeConfig pushChunkWhenStreaming calls callback when streaming is disabled', function (): void {
    $config = new RuntimeConfig();
    $config->setStreaming(false);

    $chunk = new ChatGenerationChunk(ChunkType::TextDelta, message: new AssistantMessage('test'));
    $callbackCalled = false;

    $config->pushChunkWhenStreaming($chunk, function () use (&$callbackCalled): void {
        $callbackCalled = true;
    });

    expect($callbackCalled)->toBeTrue()
        ->and($config->stream->isEmpty())->toBeTrue(); // Stream should be empty when not streaming
});

test('RuntimeConfig pushChunkWhenStreaming handles multiple chunks', function (): void {
    $config = new RuntimeConfig();
    $config->setStreaming(true);

    $chunk1 = new ChatGenerationChunk(ChunkType::TextStart, message: new AssistantMessage('test1'));
    $chunk2 = new ChatGenerationChunk(ChunkType::TextDelta, message: new AssistantMessage('test2'));

    $config->pushChunkWhenStreaming($chunk1, fn(): null => null);
    $config->pushChunkWhenStreaming($chunk2, fn(): null => null);

    $drained = $config->stream->drain();
    expect($drained)->toHaveCount(2)
        ->and($drained[0])->toBe($chunk1)
        ->and($drained[1])->toBe($chunk2);
});

test('RuntimeConfig can chain method calls', function (): void {
    $config = new RuntimeConfig();
    $exception = new Exception('Test');

    $result = $config
        ->setStreaming(true)
        ->setException($exception)
        ->configureLLM(function (LLM $llm): LLM {
            return $llm->withTemperature(0.7);
        });

    expect($result)->toBe($config)
        ->and($config->streaming)->toBeTrue()
        ->and($config->exception)->toBe($exception)
        ->and($config->getLLMConfigurator())->not->toBeNull();
});

test('RuntimeConfig configureLLM sets configurator closure', function (): void {
    $config = new RuntimeConfig();

    expect($config->getLLMConfigurator())->toBeNull();

    $configurator = function (LLM $llm): LLM {
        return $llm->withTemperature(0.7);
    };

    $result = $config->configureLLM($configurator);

    expect($result)->toBe($config) // Should return self for method chaining
        ->and($config->getLLMConfigurator())->toBe($configurator);
});

test('RuntimeConfig configureLLM can be called multiple times', function (): void {
    $config = new RuntimeConfig();

    $configurator1 = function (LLM $llm): LLM {
        return $llm->withTemperature(0.5);
    };

    $configurator2 = function (LLM $llm): LLM {
        return $llm->withTemperature(0.9);
    };

    $config->configureLLM($configurator1);
    expect($config->getLLMConfigurator())->toBe($configurator1);

    $config->configureLLM($configurator2);
    expect($config->getLLMConfigurator())->toBe($configurator2); // Should replace previous
});

test('RuntimeConfig configureLLM returns self for method chaining', function (): void {
    $config = new RuntimeConfig();

    $configurator = function (LLM $llm): LLM {
        return $llm->withTemperature(0.7);
    };

    $result = $config->configureLLM($configurator);

    expect($result)->toBeInstanceOf(RuntimeConfig::class)
        ->and($result)->toBe($config);
});

test('RuntimeConfig getLLMConfigurator returns null when not set', function (): void {
    $config = new RuntimeConfig();

    expect($config->getLLMConfigurator())->toBeNull();
});

test('RuntimeConfig LLM configurator closure receives and returns LLM instance', function (): void {
    $config = new RuntimeConfig();
    $llm = new FakeChat([
        ChatGeneration::fromMessage(new AssistantMessage('Test')),
    ]);

    $receivedLLM = null;
    $configurator = function (LLM $llm) use (&$receivedLLM): LLM {
        $receivedLLM = $llm;

        return $llm->withTemperature(0.8);
    };

    $config->configureLLM($configurator);

    $storedConfigurator = $config->getLLMConfigurator();
    expect($storedConfigurator)->not->toBeNull();

    assert($storedConfigurator !== null);

    // Call the configurator to verify it works
    $configuredLLM = $storedConfigurator($llm);

    expect($receivedLLM)->toBe($llm)
        ->and($configuredLLM)->toBeInstanceOf(LLM::class);
});

test('RuntimeConfig configureLLM with once flag marks configurator for auto-clearing', function (): void {
    $config = new RuntimeConfig();

    $configurator = function (LLM $llm): LLM {
        return $llm->withTemperature(0.7);
    };

    $config->configureLLM($configurator, once: true);

    expect($config->getLLMConfigurator())->toBe($configurator)
        ->and($config->shouldClearLLMConfigurator())->toBeTrue();
});

test('RuntimeConfig configureLLM defaults to persistent configurator', function (): void {
    $config = new RuntimeConfig();

    $configurator = function (LLM $llm): LLM {
        return $llm->withTemperature(0.7);
    };

    $config->configureLLM($configurator);

    expect($config->shouldClearLLMConfigurator())->toBeFalse();
});

test('RuntimeConfig clearLLMConfigurator removes configurator and once flag', function (): void {
    $config = new RuntimeConfig();

    $configurator = function (LLM $llm): LLM {
        return $llm->withTemperature(0.7);
    };

    $config->configureLLM($configurator, once: true);

    expect($config->getLLMConfigurator())->not->toBeNull()
        ->and($config->shouldClearLLMConfigurator())->toBeTrue();

    $config->clearLLMConfigurator();

    expect($config->getLLMConfigurator())->toBeNull()
        ->and($config->shouldClearLLMConfigurator())->toBeFalse();
});
