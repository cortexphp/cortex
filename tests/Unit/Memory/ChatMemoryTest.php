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
    $store = new InMemoryStore(new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
    ]));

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

    $message = new UserMessage('Hello!');
    $store->shouldReceive('addMessage')
        ->once()
        ->with(Mockery::on(fn($arg): bool => $arg instanceof UserMessage && $arg->content() === 'Hello!'));

    $memory = new ChatMemory($store);
    $memory->addMessage($message);

    expect($memory->getMessages())->toEqual($messages);
});

test('it defaults to in memory store', function (): void {
    $memory = new ChatMemory();

    $memory->addMessage(new UserMessage('Hello!'));

    expect($memory->getMessages())->toHaveCount(1);
    expect($memory->getMessages()[0])->toBeInstanceOf(UserMessage::class);
    expect($memory->getMessages()[0]->content())->toBe('Hello!');
});
