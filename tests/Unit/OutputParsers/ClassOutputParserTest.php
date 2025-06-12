<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use Cortex\OutputParsers\ClassOutputParser;
use Cortex\JsonSchema\Exceptions\SchemaException;

test('it can parse a class from a markdown formatted json code block', function (): void {
    $parser = new ClassOutputParser(new class () {
        public string $foo;

        public string $bar;
    });

    $output = <<<'OUTPUT'
        ```json
        {
            "foo": "bar",
            "bar": "baz"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeObject();
    expect($result->foo)->toBe('bar');
    expect($result->bar)->toBe('baz');
});

test('it cannot parse a class when properties are not public', function (): void {
    $parser = new ClassOutputParser(new class () {
        protected string $foo;

        protected string $bar;
    });

    $output = <<<'OUTPUT'
        ```json
        {
            "foo": "bar",
            "bar": "baz"
        }
        ```
        OUTPUT;

    expect(fn(): object => $parser->parse($output))
        ->toThrow(SchemaException::class);
});

test('it ignores extra properties when strict mode is enabled', function (): void {
    $parser = new ClassOutputParser(new class () {
        public string $foo;
    }, strict: true);

    $output = <<<'OUTPUT'
        ```json
        {
            "foo": "bar",
            "bar": "baz"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeObject();
    expect($result->foo)->toBe('bar');

    expect($result)->not->toHaveProperty('bar');
});

test('it can parse a class when properties do not exist in non-strict mode', function (): void {
    $parser = new ClassOutputParser(new class () {
        public string $foo;
    }, strict: false);

    $output = <<<'OUTPUT'
        ```json
        {
            "foo": "bar",
            "bar": "baz"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeObject();
    expect($result->foo)->toBe('bar');
    expect(property_exists($result, 'bar'))->toBeFalse();
});
