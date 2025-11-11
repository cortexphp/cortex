<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Templates;

use Cortex\JsonSchema\Schema;
use Illuminate\Support\Collection;
use Cortex\Pipeline\RuntimeContext;
use Cortex\Prompts\Templates\TextPromptTemplate;
use Cortex\JsonSchema\Exceptions\SchemaException;

test('it can format a prompt template', function (): void {
    $template = 'Hello, my name is {name}!';
    $prompt = new TextPromptTemplate($template);

    $variables = $prompt->variables();

    expect($variables)->toBeInstanceOf(Collection::class)->toHaveCount(1);
    expect($variables->toArray())->toBe(['name']);

    $result = $prompt->format([
        'name' => 'John',
    ]);

    expect($result)->toBe('Hello, my name is John!');
});

test('it can format a prompt template with multiple variables', function (): void {
    $template = 'Hello, my name is {name}! I am {age} years old.';
    $prompt = new TextPromptTemplate($template);

    $variables = $prompt->variables();

    expect($variables)
        ->toBeInstanceOf(Collection::class)
        ->toHaveCount(2)
        ->and($variables->toArray())->toBe(['name', 'age']);

    $result = $prompt->format([
        'name' => 'John',
        'age' => 30,
    ]);

    expect($result)->toBe('Hello, my name is John! I am 30 years old.');
});

test('it can format a prompt template with a variable that is not present when strict is false', function (): void {
    $template = 'Hello, my name is {name}! I am {age} years old.';
    $prompt = new TextPromptTemplate($template, strict: false);

    $variables = $prompt->variables();

    expect($variables)->toBeInstanceOf(Collection::class)->toHaveCount(2);
    expect($variables->toArray())->toBe(['name', 'age']);

    $result = $prompt->format([
        'name' => 'John',
    ]);

    expect($result)->toBe('Hello, my name is John! I am {age} years old.');
});

test('it can format a prompt template with a single variable that is a string', function (): void {
    $prompt = new TextPromptTemplate('Hello, my name is {name}!');

    $result = $prompt->handlePipeable('John', new RuntimeContext(), function ($formatted) {
        return $formatted;
    });

    expect($result)->toBe('Hello, my name is John!');
});

test('it throws an exception when a variable is the wrong type when strict is true', function (): void {
    $schema = Schema::object()->properties(Schema::string('name')->required());
    $prompt = new TextPromptTemplate('Hello, my name is {name}!', inputSchema: $schema, strict: true);

    $prompt->format([
        'name' => 123,
    ]);
})->throws(SchemaException::class);
