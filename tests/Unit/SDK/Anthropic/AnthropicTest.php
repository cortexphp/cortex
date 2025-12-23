<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\SDK\Anthropic;

use Generator;
use Cortex\JsonSchema\Schema;
use Saloon\Http\Faking\MockClient;
use Cortex\SDK\Anthropic\Anthropic;
use Saloon\Http\Faking\MockResponse;
use Cortex\SDK\Anthropic\Data\Messages\Usage;
use Cortex\SDK\Anthropic\Data\Messages\Message;
use Cortex\SDK\Anthropic\Requests\CreateMessage;
use Cortex\SDK\Anthropic\Data\Messages\MessageStream;
use Cortex\SDK\Anthropic\Data\Messages\TextContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\ThinkingDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\SignatureDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStart;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStart;

describe('Non-streaming messages', function (): void {
    test('it can create a message', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/simple'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $message = $anthropic->messages()->create([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 1024,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'Hello, how are you?',
                ],
            ],
        ]);

        expect($message)->toBeInstanceOf(Message::class)
            ->and($message->content)->toHaveCount(1)
            ->and($message->content[0])->toBeInstanceOf(TextContentBlock::class)
            ->and($message->content[0]->text)->toBe("Hello! I'm doing well, thank you for asking. How are you doing today? Is there anything I can help you with?")
            ->and($message->usage)->toBeInstanceOf(Usage::class);
    });

    test('it can create a message with thinking', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/thinking'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $message = $anthropic->messages()->create([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 2048,
            'thinking' => [
                'type' => 'enabled',
                'budget_tokens' => 1024,
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'What is the weight of the moon?',
                ],
            ],
        ]);

        expect($message)->toBeInstanceOf(Message::class)
            ->and($message->content)->toHaveCount(2)
            ->and($message->content[0])->toBeInstanceOf(ThinkingContentBlock::class)
            ->and($message->content[0]->thinking)->toBeString()
            ->and($message->content[0]->signature)->toBeString()
            ->and($message->content[1])->toBeInstanceOf(TextContentBlock::class)
            ->and($message->content[1]->text)->toBeString()
            ->and($message->usage)->toBeInstanceOf(Usage::class);
    });

    test('it can create a message with redacted thinking', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/redacted-thinking'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $message = $anthropic->messages()->create([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 2048,
            'betas' => ['interleaved-thinking-2025-05-14'],
            'thinking' => [
                'type' => 'enabled',
                'budget_tokens' => 1024,
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'ANTHROPIC_MAGIC_STRING_TRIGGER_REDACTED_THINKING_46C9A13E193C177646C7398A98432ECCCE4C1253D5E2D82641AC0E52CC2876CB',
                ],
            ],
        ]);

        dd($message);

        // $response = $message->getResponse();

        // expect($response->json())->toBeArray();
        // expect($response->status())->toBe(200);

        // dump($message);
    })->todo('Does not trigger redacted thinking for some reason');

    test('it can create a message with tool use', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $message = $anthropic->messages()->create([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 1024,
            'tools' => [
                [
                    'name' => 'get_weather',
                    'description' => 'Get the current weather in a given location',
                    'input_schema' => [
                        'type' => 'object',
                        'properties' => [
                            'location' => [
                                'type' => 'string',
                                'description' => 'The city and country, e.g. Manchester, UK',
                            ],
                            'unit' => [
                                'type' => 'string',
                                'enum' => ['celsius', 'fahrenheit'],
                                'description' => 'The unit of temperature, either "celsius" or "fahrenheit"',
                            ],
                        ],
                        'required' => ['location'],
                    ],
                ],
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'What is the weather in Manchester?',
                ],
            ],
        ]);

        expect($message)->toBeInstanceOf(Message::class)
            ->and($message->content)->toHaveCount(1)
            ->and($message->content[0])->toBeInstanceOf(ToolUseContentBlock::class)
            ->and($message->content[0]->name)->toBe('get_weather')
            ->and($message->content[0]->input)->toBe([
                'location' => 'Manchester, UK',
            ])
            ->and($message->usage)->toBeInstanceOf(Usage::class);
    });

    test('it can create a message with structured output', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $message = $anthropic->messages()->create([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 1024,
            'betas' => ['structured-outputs-2025-11-13'],
            'output_format' => [
                'type' => 'json_schema',
                'schema' => Schema::object()
                    ->properties(
                        Schema::string('name')->required(),
                        Schema::string('email')->required(),
                        Schema::string('plan_interest')->required(),
                        Schema::boolean('demo_requested')->required(),
                    )
                    ->additionalProperties(false)
                    ->toArray(),
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.',
                ],
            ],
        ]);

        expect($message)->toBeInstanceOf(Message::class)
            ->and($message->content)->toHaveCount(1)
            ->and($message->content[0])->toBeInstanceOf(TextContentBlock::class)
            ->and($message->content[0]->text)->toBe('{"name":"John Smith","email":"john@example.com","plan_interest":"Enterprise","demo_requested":true}')
            ->and($message->usage)->toBeInstanceOf(Usage::class);
    });
});

describe('Streaming messages', function (): void {
    test('it can create a streamed message', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/simple-streamed'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $response = $anthropic->messages()->stream([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 1024,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'Hello, how are you?',
                ],
            ],
        ]);

        expect($response)->toBeInstanceOf(MessageStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(10)
            ->and($events[0])->toBeInstanceOf(MessageStart::class)
            ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
            ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
            ->and($events[7])->toBeInstanceOf(ContentBlockStop::class)
            ->and($events[8])->toBeInstanceOf(MessageDelta::class)
            ->and($events[9])->toBeInstanceOf(MessageStop::class);
    });

    test('it can create a streamed message with thinking', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/thinking-streamed'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $response = $anthropic->messages()->stream([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 2048,
            'thinking' => [
                'type' => 'enabled',
                'budget_tokens' => 1024,
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'What is the weight of the moon?',
                ],
            ],
        ]);

        expect($response)->toBeInstanceOf(MessageStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(112)
            ->and($events[0])->toBeInstanceOf(MessageStart::class)
            ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
            ->and($events[1]->contentBlock)->toBeInstanceOf(ThinkingContentBlock::class)

            ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
            ->and($events[2]->delta)->toBeInstanceOf(ThinkingDelta::class)

            ->and($events[60])->toBeInstanceOf(ContentBlockDelta::class)
            ->and($events[60]->delta)->toBeInstanceOf(SignatureDelta::class)
            ->and($events[60]->delta->signature)->toBeString()

            ->and($events[62])->toBeInstanceOf(ContentBlockStart::class)
            ->and($events[62]->contentBlock)->toBeInstanceOf(TextContentBlock::class)
            ->and($events[62]->contentBlock->text)->toBeString()

            ->and($events[110])->toBeInstanceOf(MessageDelta::class)
            ->and($events[110]->stopReason)->toBe('end_turn')
            ->and($events[110]->cumulativeUsage)->toBeInstanceOf(Usage::class)

            ->and($events[111])->toBeInstanceOf(MessageStop::class);
    });

    test('it can create a streamed message with tool use', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/tool-use-streamed'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $response = $anthropic->messages()->stream([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 1024,
            'tools' => [
                [
                    'name' => 'get_weather',
                    'description' => 'Get the current weather in a given location',
                    'input_schema' => [
                        'type' => 'object',
                        'properties' => [
                            'location' => [
                                'type' => 'string',
                                'description' => 'The city and country, e.g. Manchester, UK',
                            ],
                            'unit' => [
                                'type' => 'string',
                                'enum' => ['celsius', 'fahrenheit'],
                                'description' => 'The unit of temperature, either "celsius" or "fahrenheit"',
                            ],
                        ],
                        'required' => ['location'],
                    ],
                ],
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'What is the weather in Manchester?',
                ],
            ],
        ]);

        expect($response)->toBeInstanceOf(MessageStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(10)
            ->and($events[0])->toBeInstanceOf(MessageStart::class)
            ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
            ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
            ->and($events[7])->toBeInstanceOf(ContentBlockStop::class)
            ->and($events[8])->toBeInstanceOf(MessageDelta::class)
            ->and($events[9])->toBeInstanceOf(MessageStop::class);
    });

    test('it can create a streamed message with structured output', function (): void {
        MockClient::global([
            CreateMessage::class => MockResponse::fixture('anthropic/messages/structured-output-streamed'),
        ]);

        $anthropic = new Anthropic('test-api-key');

        $response = $anthropic->messages()->stream([
            'model' => 'claude-sonnet-4-5-20250929',
            'max_tokens' => 1024,
            'betas' => ['structured-outputs-2025-11-13'],
            'output_format' => [
                'type' => 'json_schema',
                'schema' => Schema::object()
                    ->properties(
                        Schema::string('name')->required(),
                        Schema::string('email')->required(),
                        Schema::string('plan_interest')->required(),
                        Schema::boolean('demo_requested')->required(),
                    )
                    ->additionalProperties(false)
                    ->toArray(),
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => 'Extract the key information from this email: John Smith (john@example.com) is interested in our Enterprise plan and wants to schedule a demo for next Tuesday at 2pm.',
                ],
            ],
        ]);

        expect($response)->toBeInstanceOf(MessageStream::class)
            ->and($response->getIterator())->toBeInstanceOf(Generator::class);

        $events = iterator_to_array($response->getIterator());

        expect($events)->toHaveCount(11)
            ->and($events[0])->toBeInstanceOf(MessageStart::class)
            ->and($events[1])->toBeInstanceOf(ContentBlockStart::class)
            ->and($events[2])->toBeInstanceOf(ContentBlockDelta::class)
            ->and($events[8])->toBeInstanceOf(ContentBlockStop::class)
            ->and($events[9])->toBeInstanceOf(MessageDelta::class)
            ->and($events[10])->toBeInstanceOf(MessageStop::class);
    });
});
