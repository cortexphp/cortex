<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use Cortex\JsonSchema\SchemaFactory;
use Cortex\Exceptions\OutputParserException;
use Cortex\OutputParsers\StructuredOutputParser;
use Cortex\JsonSchema\Exceptions\SchemaException;

test('it can parse json from a markdown formatted json code block', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::string('foo'),
        ),
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "foo": "bar"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result['foo'])->toBe('bar');
});

test('it can parse complex nested objects', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::object('user')->properties(
                SchemaFactory::string('name'),
                SchemaFactory::integer('age'),
                SchemaFactory::array('hobbies'),
            ),
        ),
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "user": {
                "name": "John Doe",
                "age": 30,
                "hobbies": ["reading", "coding", "gaming"]
            }
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result['user'])->toBeArray();
    expect($result['user']['name'])->toBe('John Doe');
    expect($result['user']['age'])->toBe(30);
    expect($result['user']['hobbies'])->toBeArray();
    expect($result['user']['hobbies'])->toHaveCount(3);
});

test('it can parse arrays of objects', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::array('items'),
        ),
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "items": [
                {"id": "1", "value": "first"},
                {"id": "2", "value": "second"}
            ]
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result['items'])->toBeArray();
    expect($result['items'])->toHaveCount(2);
    expect($result['items'][0]['id'])->toBe('1');
    expect($result['items'][1]['value'])->toBe('second');
});

test('it throws exception for invalid JSON', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::string('foo'),
        ),
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "foo": "bar",
            invalid json here
        }
        ```
        OUTPUT;

    expect(fn(): array => $parser->parse($output))->toThrow(OutputParserException::class);
});

test('it handles different data types correctly', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::string('string'),
            SchemaFactory::integer('integer'),
            SchemaFactory::boolean('boolean'),
            SchemaFactory::number('float'),
        ),
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "string": "test",
            "integer": 42,
            "boolean": true,
            "float": 3.14
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result['string'])->toBe('test');
    expect($result['integer'])->toBe(42);
    expect($result['boolean'])->toBeTrue();
    expect($result['float'])->toBe(3.14);
});

test('it throws exception for missing required properties', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::string('required')->required(),
            SchemaFactory::string('optional'),
        ),
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "optional": "value"
        }
        ```
        OUTPUT;

    expect(fn(): array => $parser->parse($output))->toThrow(SchemaException::class);
});

test('it allows extra properties when strict mode is disabled', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::string('required'),
        ),
        strict: false,
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "required": "value",
            "extra": "this should be allowed"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result['required'])->toBe('value');
    expect($result['extra'])->toBe('this should be allowed');
});

test('it doesnt allow extra properties when strict mode is enabled', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::string('required'),
        ),
        strict: true,
    );
    $output = <<<'OUTPUT'
        ```json
        {
            "required": "value",
            "extra": "this should be allowed"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result['required'])->toBe('value');
    expect($result)->not->toHaveKey('extra');
});

test('it can handle empty objects when schema allows', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object(),
        strict: false,
    );
    $output = <<<'OUTPUT'
        ```json
        {}
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result)->toBeEmpty();
});

test('it validates nested object properties', function (): void {
    $parser = new StructuredOutputParser(
        SchemaFactory::object()->properties(
            SchemaFactory::object('person')->properties(
                SchemaFactory::string('name')->pattern('^[A-Za-z\s]+$')->required(),
                SchemaFactory::integer('age')->minimum(0)->maximum(150)->required(),
            ),
        ),
    );

    $validOutput = <<<'OUTPUT'
        ```json
        {
            "person": {
                "name": "John Doe",
                "age": 25
            }
        }
        ```
        OUTPUT;

    $result = $parser->parse($validOutput);
    expect($result['person']['name'])->toBe('John Doe');
    expect($result['person']['age'])->toBe(25);

    $invalidOutput = <<<'OUTPUT'
        ```json
        {
            "person": {
                "name": "John123",
                "age": 200
            }
        }
        ```
        OUTPUT;

    expect(fn(): array => $parser->parse($invalidOutput))->toThrow(SchemaException::class);
});
