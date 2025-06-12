<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Data\Messages;

use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\Messages\ToolMessage;

test('it can create a tool message', function (): void {
    $message = new ToolMessage('The weather is nice today!', 'foo_123');

    expect($message->role)->and($message->role())->toBe(MessageRole::Tool);
    expect($message->content)->and($message->content())->toBe('The weather is nice today!');
    expect($message->id)->toBe('foo_123');

    $messageArray = $message->toArray();

    expect($messageArray)->toBeArray();
    expect($messageArray)->toBe([
        'role' => 'tool',
        'content' => 'The weather is nice today!',
        'id' => 'foo_123',
    ]);

    expect($message->format())->toBe('Tool: The weather is nice today!');
});
