<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Data\Messages;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Messages\AssistantMessage;

test('it can create an assistant message', function (): void {
    $message = new AssistantMessage('Hello, how are you?');

    expect($message->role)->and($message->role())->toBe(MessageRole::Assistant);
    expect($message->content)->and($message->content())->toBe('Hello, how are you?');
    expect($message->toolCalls)->toBeNull();
    expect($message->name)->toBeNull();

    $messageArray = $message->toArray();

    expect($messageArray)->toBeArray();
    expect($messageArray)->toBe([
        'role' => 'assistant',
        'content' => 'Hello, how are you?',
    ]);

    expect($message->format())->toBe('Assistant: Hello, how are you?');
});

test('it can create an assistant message with tool calls', function (): void {
    $toolCalls = new ToolCallCollection([
        new ToolCall('search', new FunctionCall('search', [
            'query' => 'Hello, how are you?',
        ])),
    ]);

    $message = new AssistantMessage(toolCalls: $toolCalls);

    expect($message->role)->toBe(MessageRole::Assistant);
    expect($message->content)->toBeNull();
    expect($message->toolCalls)->toBe($toolCalls);
    expect($message->hasToolCalls())->toBeTrue();
});
