<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Memory\Stores;

use Mockery;
use Psr\SimpleCache\CacheInterface;
use Cortex\Memory\Stores\CacheStore;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;

test('messages can be retrieved from cache', function (): void {
    /** @var CacheInterface&Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);
    $messages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
    ]);

    $cache->shouldReceive('get')
        ->once()
        ->with('cortex:memory:messages')
        ->andReturn($messages);

    $store = new CacheStore($cache);
    $result = $store->getMessages();

    expect($result)->toBeInstanceOf(MessageCollection::class)
        ->and($result)->toHaveCount(1)
        ->and($result[0])->toBeInstanceOf(SystemMessage::class)
        ->and($result[0]->content())->toBe('You are a helpful assistant.');
});

test('messages can be added to cache', function (): void {
    /** @var CacheInterface&Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);
    $cache->shouldReceive('get')
        ->once()
        ->with('cortex:memory:messages')
        ->andReturn(null);

    $cache->shouldReceive('set')
        ->once()
        ->with('cortex:memory:messages', Mockery::type(MessageCollection::class), null)
        ->andReturnTrue();

    $store = new CacheStore($cache);
    $store->addMessage(new UserMessage('Hello!'));
});

test('multiple messages can be added to cache', function (): void {
    /** @var CacheInterface&Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);
    $initialMessages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
    ]);

    $expectedMessages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
        new UserMessage('Hello!'),
        new AssistantMessage('Hi there!'),
    ]);

    $cache->shouldReceive('get')
        ->twice()
        ->with('cortex:memory:messages')
        ->andReturn($initialMessages, $expectedMessages);

    $cache->shouldReceive('set')
        ->once()
        ->with('cortex:memory:messages', Mockery::type(MessageCollection::class), null)
        ->andReturnTrue();

    $store = new CacheStore($cache);
    $store->addMessages([
        new UserMessage('Hello!'),
        new AssistantMessage('Hi there!'),
    ]);

    // Verify the messages were added correctly
    $messages = $store->getMessages();
    expect($messages)->toHaveCount(3)
        ->and($messages[0])->toBeInstanceOf(SystemMessage::class)
        ->and($messages[0]->content())->toBe('You are a helpful assistant.')
        ->and($messages[1])->toBeInstanceOf(UserMessage::class)
        ->and($messages[1]->content())->toBe('Hello!')
        ->and($messages[2])->toBeInstanceOf(AssistantMessage::class)
        ->and($messages[2]->content())->toBe('Hi there!');
});

test('custom cache key can be used', function (): void {
    /** @var CacheInterface&Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);
    $cache->shouldReceive('get')
        ->once()
        ->with('custom:key')
        ->andReturn(null);

    $cache->shouldReceive('set')
        ->once()
        ->with('custom:key', Mockery::type(MessageCollection::class), null)
        ->andReturnTrue();

    $store = new CacheStore($cache, 'custom:key');
    $store->addMessage(new UserMessage('Hello!'));
});

test('ttl can be set for cache', function (): void {
    /** @var CacheInterface&Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);
    $cache->shouldReceive('get')
        ->once()
        ->with('cortex:memory:messages')
        ->andReturn(null);

    $cache->shouldReceive('set')
        ->once()
        ->with('cortex:memory:messages', Mockery::type(MessageCollection::class), 3600)
        ->andReturnTrue();

    $store = new CacheStore($cache, ttl: 3600);
    $store->addMessage(new UserMessage('Hello!'));
});
