<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Builders;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ChatResult;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\JsonSchema\Types\StringSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\JsonSchema\Exceptions\SchemaException;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;

test('it can build a chat prompt template', function (): void {
    $builder = new ChatPromptBuilder();

    $prompt = $builder
        ->messages([
            new UserMessage('What is the capital of {country}?'),
        ])
        ->inputSchemaProperties(
            new StringSchema('country'),
        )
        ->metadata(provider: 'openai', model: 'gpt-4o')
        ->build();

    expect($prompt->messages)->toBeInstanceOf(MessageCollection::class);
    expect($prompt->inputSchema)->toBeInstanceOf(ObjectSchema::class);
    expect($prompt->metadata)->toBeInstanceOf(PromptMetadata::class)
        ->and($prompt->metadata->provider)->toBe('openai')
        ->and($prompt->metadata->model)->toBe('gpt-4o');

    $result = $prompt->format([
        'country' => 'France',
    ]);

    expect($result)->toBeInstanceOf(MessageCollection::class);
    expect($result->first())->toBeInstanceOf(UserMessage::class);
    expect($result->first()->text())->toBe('What is the capital of France?');

    $agentBuilder = $prompt->agentBuilder();

    expect($agentBuilder)->toBeInstanceOf(GenericAgentBuilder::class)
        ->and($agentBuilder->prompt())->toBe($prompt);

    expect(fn(): MessageCollection => $prompt->format([
        'country' => 123,
    ]))
        ->toThrow(SchemaException::class, 'The properties must match schema: country');
});

test('it can build a chat prompt template with structured output', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"setup":"Why did the dog sit in the shade?","punchline":"Because he didn\'t want to be a hot dog!"}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $builder = new ChatPromptBuilder();

    $prompt = $builder
        ->messages([
            new UserMessage('Tell me a joke about {topic}'),
        ])
        ->inputSchemaProperties(
            new StringSchema('topic'),
        )
        ->metadata(
            provider: $llm,
            structuredOutput: Schema::object()->properties(
                Schema::string('setup')->required(),
                Schema::string('punchline')->required(),
            ),
        )
        ->build();

    $result = $prompt->llm()->invoke([
        'topic' => 'dogs',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class);
    expect($result->content())->toBe([
        'setup' => 'Why did the dog sit in the shade?',
        'punchline' => "Because he didn't want to be a hot dog!",
    ]);
});
