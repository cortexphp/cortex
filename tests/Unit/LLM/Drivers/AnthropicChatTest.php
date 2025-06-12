<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\LLM\Drivers;

use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Drivers\AnthropicChat;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Anthropic\Responses\Messages\CreateResponse as ChatCreateResponse;
use Anthropic\Responses\Messages\CreateStreamedResponse as ChatCreateStreamedResponse;

test('it responds to messages', function (): void {
    $llm = AnthropicChat::fake([
        ChatCreateResponse::fake([
            'content' => [
                [
                    'type' => 'text',
                    'text' => 'I am doing well, thank you for asking!',
                ],
            ],
        ]),
    ]);

    $result = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($result->rawResponse)->toBeArray()->not->toBeEmpty()
        ->and($result->generations)->toHaveCount(1)
        ->and($result->generation->message)->toBeInstanceOf(AssistantMessage::class)
        ->and($result->generation->message->content)->toBe('I am doing well, thank you for asking!');
});

test('it can stream', function (): void {
    $llm = AnthropicChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../../fixtures/anthropic/chat-stream.txt', 'r')),
    ]);

    $llm->withStreaming();

    $chunks = $llm->invoke([
        new UserMessage('Hello, how are you?'),
    ]);

    expect($chunks)->toBeInstanceOf(ChatStreamResult::class);

    // foreach ($chunks as $chunk) {
    //     dump($chunk);
    // }

    // expect($chunks)->toBeInstanceOf(ChatStreamResult::class)
    //     ->and($chunks->generations)->toHaveCount(1)
    //     ->and($chunks->generation->message)->toBeInstanceOf(AssistantMessage::class)
    //     ->and($chunks->generation->message->content)->toBe('Hello!');
});
