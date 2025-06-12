<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use Cortex\OutputParsers\JsonOutputParser;
use Cortex\Exceptions\OutputParserException;

test('it can parse json from a markdown formatted json code block', function (): void {
    $parser = new JsonOutputParser();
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

test('it can parse json from a markdown formatted json code block with language when it has text before/after the code block', function (): void {
    $parser = new JsonOutputParser();
    $output = <<<'OUTPUT'
        # Some text before the code block.

        ```json
        {
            "foo": "bar"
        }
        ```
        Some text after the code block.
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result['foo'])->toBe('bar');
});

test('it can parse json from a markdown formatted code block without language', function (): void {
    $parser = new JsonOutputParser();
    $output = <<<'OUTPUT'
        ```
        {
            "foo": "bar"
        }
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result['foo'])->toBe('bar');
});

test('it can parse json from a plain json string', function (): void {
    $parser = new JsonOutputParser();
    $output = <<<'OUTPUT'
        {
            "foo": "bar"
        }
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result['foo'])->toBe('bar');
});

test('it can parse partial strings', function (string $output, array $expected): void {
    $parser = new JsonOutputParser();

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result)->toEqual($expected);
})->with([
    [
        '{"foo": "ba',
        [
            'foo' => 'ba',
        ],
    ],
    [
        '{"foo": "bar"',
        [
            'foo' => 'bar',
        ],
    ],
    [
        '{"foo": "bar", "baz": {"hel',
        [
            'foo' => 'bar',
            'baz' => [
                'hel' => null,
            ],
        ],
    ],
    [
        '{"hello": {"world"}}',
        [
            'hello' => [],
        ],
    ],
]);

test('it throws an exception if it cannot parse json', function (): void {
    $parser = new JsonOutputParser();

    expect(fn(): array => $parser->parse('foo'))
        ->toThrow(OutputParserException::class, 'Could not parse JSON from output.');
});
