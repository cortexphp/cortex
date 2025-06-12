<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Builders;

use Cortex\JsonSchema\SchemaFactory;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\JsonSchema\Types\StringSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\JsonSchema\Exceptions\SchemaException;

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

    expect(fn(): MessageCollection => $prompt->format([
        'country' => 123,
    ]))
        ->toThrow(SchemaException::class, 'The properties must match schema: country');
});

test('it can build a chat prompt template with structured output', function (): void {
    $builder = new ChatPromptBuilder();

    $prompt = $builder
        ->messages([
            new UserMessage('Write a poem about {topic}'),
        ])
        ->inputSchemaProperties(
            new StringSchema('topic'),
        )
        ->metadata(
            provider: 'ollama',
            model: 'gemma3:12b',
            structuredOutput: SchemaFactory::object()->properties(SchemaFactory::string('poem')),
        )
        ->build();

    $writePoem = $prompt->llm();

    foreach ($writePoem->stream([
        'topic' => 'Dragons',
    ]) as $chunk) {
        dump($chunk->parsedOutput);
    }
})->todo('mock output');
