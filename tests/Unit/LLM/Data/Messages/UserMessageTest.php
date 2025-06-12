<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Data\Messages;

use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\Content\FileContent;
use Cortex\LLM\Data\Messages\Content\TextContent;

test('it can create a user message', function (): void {
    $message = new UserMessage('I am good thanks!');

    expect($message->role)->and($message->role())->toBe(MessageRole::User);
    expect($message->content)->and($message->content())->toBe('I am good thanks!');
    expect($message->name)->toBeNull();

    $messageArray = $message->toArray();

    expect($messageArray)->toBeArray();
    expect($messageArray)->toBe([
        'role' => 'user',
        'content' => 'I am good thanks!',
    ]);

    expect($message->format())->toBe('User: I am good thanks!');
});

test('it can create a user message with multiple content', function (): void {
    $message = new UserMessage([
        new TextContent('What is in this image?'),
        new FileContent('https://example.com/image.png'),
    ]);

    expect($message->role)->and($message->role())->toBe(MessageRole::User);
    expect($message->content)->and($message->content())->toBeArray();
    expect($message->content())->toHaveLength(2);
    expect($message->text())->toBe('What is in this image?');
});

test('it can attach content to a user message', function (): void {
    $message = new UserMessage('Hello');

    $message = $message->attach(new FileContent('https://example.com/image.png'));

    $content = $message->content();

    expect($content)->toBeArray()->and($content)->toHaveLength(2);
    expect($content[0])->toBeInstanceOf(TextContent::class);
    expect($content[1])->toBeInstanceOf(FileContent::class);
});
