<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Data\Messages;

use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\Messages\SystemMessage;

test('it can create a system message', function (): void {
    $message = new SystemMessage('You are a helpful assistant.');

    expect($message->role)->and($message->role())->toBe(MessageRole::System);
    expect($message->content)->and($message->content())->toBe('You are a helpful assistant.');
    expect($message->name)->toBeNull();

    $messageArray = $message->toArray();

    expect($messageArray)->toBeArray();
    expect($messageArray)->toBe([
        'role' => 'system',
        'content' => 'You are a helpful assistant.',
    ]);

    expect($message->format())->toBe('System: You are a helpful assistant.');
});
