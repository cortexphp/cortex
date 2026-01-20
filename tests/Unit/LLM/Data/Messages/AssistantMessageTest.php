<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Data\Messages;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;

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

test('it concatenates multiple text content blocks', function (): void {
    $message = new AssistantMessage([
        new TextContent('First part'),
        new TextContent('Second part'),
        new TextContent('Third part'),
    ]);

    expect($message->text())->toBe("First part\nSecond part\nThird part");
});

test('it extracts text from mixed content array', function (): void {
    $message = new AssistantMessage([
        new TextContent('Text content'),
        new ImageContent('data:image/png;base64,abc123'),
        new TextContent('More text'),
    ]);

    expect($message->text())->toBe("Text content\nMore text");
});

test('it returns null for text when content is null', function (): void {
    $message = new AssistantMessage();

    expect($message->text())->toBeNull();
});

test('it returns null for text when no text content exists', function (): void {
    $message = new AssistantMessage([
        new ImageContent('data:image/png;base64,abc123'),
    ]);

    expect($message->text())->toBeNull();
});

test('it concatenates multiple reasoning content blocks', function (): void {
    $message = new AssistantMessage([
        new ReasoningContent('First reasoning'),
        new ReasoningContent('Second reasoning'),
        new ReasoningContent('Third reasoning'),
    ]);

    expect($message->reasoning())->toBe("First reasoning\nSecond reasoning\nThird reasoning");
});

test('it extracts reasoning from mixed content array', function (): void {
    $message = new AssistantMessage([
        new TextContent('Text content'),
        new ReasoningContent('Reasoning content'),
        new ImageContent('data:image/png;base64,abc123'),
        new ReasoningContent('More reasoning'),
    ]);

    expect($message->reasoning())->toBe("Reasoning content\nMore reasoning");
});

test('it returns null for reasoning when content is null', function (): void {
    $message = new AssistantMessage();

    expect($message->reasoning())->toBeNull();
});

test('it returns null for reasoning when no reasoning content exists', function (): void {
    $message = new AssistantMessage([
        new TextContent('Text content'),
        new ImageContent('data:image/png;base64,abc123'),
    ]);

    expect($message->reasoning())->toBeNull();
});
