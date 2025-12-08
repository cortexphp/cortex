<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Memory;

use Mockery;
use Cortex\Memory\ChatMemory;
use Cortex\Memory\Contracts\Store;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;

test('messages can be added to memory', function (): void {
    $store = new InMemoryStore(
        threadId: 'test-thread-1',
        messages: new MessageCollection([
            new SystemMessage('You are a helpful assistant.'),
        ]),
    );

    $memory = new ChatMemory(store: $store);

    $memory->addMessage(new UserMessage('Hello, how are you?'));
    $memory->addMessage(new AssistantMessage('I am fine, thank you!'));

    expect($memory->getMessages())->toHaveCount(3);
});

test('it can limit the number of messages returned', function (): void {
    $memory = new ChatMemory(limit: 2);

    $memory->addMessage(new SystemMessage('You are a helpful assistant.'));
    $memory->addMessage(new UserMessage('Hello, how are you?'));
    $memory->addMessage(new AssistantMessage('I am fine, thank you!'));

    expect($memory->getMessages())->toHaveCount(2);
    expect($memory->getMessages()->toArray())->toBe([
        [
            'role' => 'user',
            'content' => 'Hello, how are you?',
        ],
        [
            'role' => 'assistant',
            'content' => 'I am fine, thank you!',
        ],
    ]);
});

test('it can use a custom store', function (): void {
    /** @var Store&Mockery\MockInterface $store */
    $store = mock(Store::class);
    $messages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
    ]);

    $store->shouldReceive('getMessages')
        ->once()
        ->andReturn($messages);

    $store->shouldReceive('getThreadId')
        ->andReturn('custom-thread-id');

    $message = new UserMessage('Hello!');
    $store->shouldReceive('addMessage')
        ->once()
        ->with(Mockery::on(fn($arg): bool => $arg instanceof UserMessage && $arg->content() === 'Hello!'));

    $memory = new ChatMemory($store);
    $memory->addMessage($message);

    expect($memory->getMessages())->toEqual($messages);
    expect($memory->getThreadId())->toBe('custom-thread-id');
});

test('it defaults to in memory store', function (): void {
    $memory = new ChatMemory();

    $memory->addMessage(new UserMessage('Hello!'));

    expect($memory->getMessages())->toHaveCount(1);
    expect($memory->getMessages()[0])->toBeInstanceOf(UserMessage::class);
    expect($memory->getMessages()[0]->content())->toBe('Hello!');
});

test('threadId is auto-generated if not provided', function (): void {
    $memory = new ChatMemory();

    expect($memory->getThreadId())->not->toBeNull()
        ->and($memory->getThreadId())->toBeString()
        ->and(strlen($memory->getThreadId()))->toBeGreaterThan(0);
});

test('threadId is auto-generated when store is not provided', function (): void {
    $memory = new ChatMemory();

    // threadId should be auto-generated
    expect($memory->getThreadId())->not->toBeNull()
        ->and($memory->getThreadId())->toBeString()
        ->and(strlen($memory->getThreadId()))->toBeGreaterThan(0);
});

test('it can use threadId from store when not explicitly set', function (): void {
    $store = new InMemoryStore(threadId: 'store-thread-id');
    $memory = new ChatMemory(store: $store);

    // When store has threadId, it should be used (not auto-generated)
    expect($memory->getThreadId())->toBe('store-thread-id');
});
