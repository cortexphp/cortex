<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Data\Messages;

use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\LLM\Data\Messages\Content\TextContent;

test('it can create a message collection', function (): void {
    $messages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
        new UserMessage('What is the capital of France?'),
        new AssistantMessage('The capital of France is Paris.'),
    ]);

    expect($messages->count())->toBe(3);
    expect($messages[0]->role())->toBe(MessageRole::System);
    expect($messages[0]->text())->toBe('You are a helpful assistant.');
    expect($messages[1]->role())->toBe(MessageRole::User);
    expect($messages[1]->text())->toBe('What is the capital of France?');
    expect($messages[2]->role())->toBe(MessageRole::Assistant);
    expect($messages[2]->text())->toBe('The capital of France is Paris.');

    expect($messages->format())->toBe(
        <<<TEXT
            System: You are a helpful assistant.
            User: What is the capital of France?
            Assistant: The capital of France is Paris.
            TEXT,
    );

    expect($messages->toArray())->toBe([
        [
            'role' => 'system',
            'content' => 'You are a helpful assistant.',
        ],
        [
            'role' => 'user',
            'content' => 'What is the capital of France?',
        ],
        [
            'role' => 'assistant',
            'content' => 'The capital of France is Paris.',
        ],
    ]);
});

test('it can get and replace the placeholders', function (): void {
    $messages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
        new MessagePlaceholder('history'),
    ]);

    expect($messages->getPlaceholders()->count())->toBe(1);

    expect($messages->format())->toBe('System: You are a helpful assistant.');

    $messages = $messages->replacePlaceholder('history', new MessageCollection([
        new UserMessage([
            new TextContent('What is the capital of France?'),
        ]),
        new AssistantMessage('The capital of France is Paris.'),
    ]));

    expect($messages->format())->toBe(
        <<<TEXT
            System: You are a helpful assistant.
            User: What is the capital of France?
            Assistant: The capital of France is Paris.
            TEXT,
    );
});
