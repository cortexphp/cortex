<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers;

use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Drivers\FakeChat;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;

test('it responds to messages', function (): void {
    $llm = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage('I am doing well, thank you for asking!'),
        ),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->generation)->toBeInstanceOf(ChatGeneration::class)
        ->and($result->generation->message)->toBeInstanceOf(AssistantMessage::class)
        ->and($result->generation->message->content)->toBe('I am doing well, thank you for asking!');

    // Each fake message can only be used once.
    expect(fn(): ChatResult|ChatStreamResult => $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]))->toThrow(LLMException::class, 'No more generations available in the Fake LLM driver.');
});

test('it can stream', function (): void {
    $llm = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage('I am doing well, thank you for asking!'),
        ),
    ], streaming: true);

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    $output = $chunks->reduce(function (string $carry, ChatGenerationChunk $chunk) {
        expect($chunk)->toBeInstanceOf(ChatGenerationChunk::class)
            ->and($chunk->message)->toBeInstanceOf(AssistantMessage::class)
            ->and('I am doing well, thank you for asking!')->toContain($chunk->message->content);

        return $carry . $chunk->message->content;
    }, '');

    expect($output)->toBe('I am doing well, thank you for asking!');
});
