<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Memory;

use OpenAI\Testing\ClientFake;
use Cortex\Memory\ChatSummaryMemory;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use OpenAI\Responses\Chat\CreateResponse;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;

test('messages can be added to memory', function (): void {
    $client = new ClientFake([
        CreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'You asked if I knew your favourite food, and I said I do not. You then told me it was pizza.',
                    ],
                ],
            ],
        ]),
    ]);

    $memory = new ChatSummaryMemory(
        llm: new OpenAIChat($client, 'gpt-4o-mini', ModelProvider::OpenAI),
        summariseAfter: 2,
    );

    $memory->addMessage(new UserMessage('Can you guess my favourite food?'));
    $memory->addMessage(new AssistantMessage('I am not sure, can you tell me?'));
    $memory->addMessage(new UserMessage('My favourite food is pizza'));

    $messages = $memory->getMessages();

    expect($messages)->toHaveCount(1);

    $message = $messages->first();

    expect($message)->toBeInstanceOf(AssistantMessage::class);
    expect($message->text())->toBe('You asked if I knew your favourite food, and I said I do not. You then told me it was pizza.');
});

test('it will not summarise if the number of messages is less than the summariseAfter limit', function (): void {
    $client = new ClientFake([
        CreateResponse::fake([
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'You asked if I knew your favourite food, and I said I do not. You then told me it was pizza.',
                    ],
                ],
            ],
        ]),
    ]);

    $memory = new ChatSummaryMemory(
        llm: new OpenAIChat($client, 'gpt-4o', ModelProvider::OpenAI),
        summariseAfter: 2,
    );

    $memory->addMessage(new UserMessage('Can you guess my favourite food?'));
    $memory->addMessage(new AssistantMessage('I am not sure, can you tell me?'));

    $messages = $memory->getMessages();

    expect($messages)->toHaveCount(2);
});
