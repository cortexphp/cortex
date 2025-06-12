<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Builders;

use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\JsonSchema\Types\StringSchema;
use Cortex\Prompts\Builders\TextPromptBuilder;
use Cortex\JsonSchema\Exceptions\SchemaException;

test('it can build a text prompt template', function (): void {
    $builder = new TextPromptBuilder();

    $prompt = $builder
        ->text('What is the capital of {country}?')
        ->inputSchemaProperties(
            new StringSchema('country'),
        )
        ->metadata(provider: 'openai', model: 'gpt-4o')
        ->build();

    expect($prompt->text)->toBe('What is the capital of {country}?');
    expect($prompt->inputSchema)->toBeInstanceOf(ObjectSchema::class);
    expect($prompt->metadata)->toBeInstanceOf(PromptMetadata::class)
        ->and($prompt->metadata->provider)->toBe('openai')
        ->and($prompt->metadata->model)->toBe('gpt-4o');

    $result = $prompt->format([
        'country' => 'France',
    ]);

    expect($result)->toBe('What is the capital of France?');

    expect(fn(): string => $prompt->format([
        'country' => 123,
    ]))
        ->toThrow(SchemaException::class, 'The properties must match schema: country');
});
