<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use Cortex\OutputParsers\XmlOutputParser;
use Cortex\Exceptions\OutputParserException;

test('it can parse xml from a markdown formatted xml code block', function (): void {
    $parser = new XmlOutputParser();
    $output = <<<'OUTPUT'
        ```xml
        <person>
            <name>John Doe</name>
            <age>30</age>
            <details>
                <occupation>Developer</occupation>
            </details>
        </person>
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
    expect($result['person']['name'])->toBe('John Doe');
    expect($result['person']['age'])->toBe('30');
    expect($result['person']['details']['occupation'])->toBe('Developer');
});

test('it ignores parameters', function (): void {
    $parser = new XmlOutputParser();
    $output = <<<'OUTPUT'
        <root>
            <foo bar="baz">qux</foo>
        </root>
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBeArray();
})->todo();

test('it throws an exception if it cannot parse xml', function (): void {
    $parser = new XmlOutputParser();

    expect(fn(): array => $parser->parse('<foo><bar></foo>'))
        ->toThrow(OutputParserException::class, 'Could not parse XML from output.');
});
