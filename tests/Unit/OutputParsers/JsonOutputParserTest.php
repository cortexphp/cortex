<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use Cortex\Pipeline;
use Cortex\Events\OutputParserEnd;
use Cortex\Events\OutputParserError;
use Cortex\Events\OutputParserStart;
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
            'baz' => [],
        ],
    ],
    [
        '{"hello": {"world"}}',
        [
            'hello' => [],
        ],
    ],
    [
        '{"foo": "bar", "baz": 1',
        [
            'foo' => 'bar',
            'baz' => 1,
        ],
    ],
    [
        '{"array": [1, 2, 3',
        [
            'array' => [1, 2, 3],
        ],
    ],
    [
        '{"numbers": [1, 2, ',
        [
            'numbers' => [1, 2],
        ],
    ],
    [
        '{"open_object": {',
        [
            'open_object' => [],
        ],
    ],
    [
        '{"nested": {"key": "val',
        [
            'nested' => [
                'key' => 'val',
            ],
        ],
    ],
    [
        '{"array": [',
        [
            'array' => [],
        ],
    ],
    [
        '{"missing_colon" "oops"}',
        [
            'missing_colon' => 'oops',
        ],
    ],
]);

test('it throws an exception if it cannot parse json', function (): void {
    $parser = new JsonOutputParser();

    expect(fn(): array => $parser->parse('foo'))
        ->toThrow(OutputParserException::class, 'Could not parse JSON from output.');
});

test('OutputParser instance-specific listeners work correctly', function (): void {
    $parser = new JsonOutputParser();

    $startCalled = false;
    $endCalled = false;

    $parser->onStart(function (OutputParserStart $event) use ($parser, &$startCalled): void {
        $startCalled = true;
        expect($event->outputParser)->toBe($parser);
        expect($event->payload)->toBeString();
    });

    $parser->onEnd(function (OutputParserEnd $event) use ($parser, &$endCalled): void {
        $endCalled = true;
        expect($event->outputParser)->toBe($parser);
        expect($event->parsed)->toBeArray();
    });

    $pipeline = new Pipeline($parser);
    $output = '{"foo": "bar"}';
    $result = $pipeline->invoke($output);

    expect($result)->toBeArray();
    expect($result['foo'])->toBe('bar');
    expect($startCalled)->toBeTrue();
    expect($endCalled)->toBeTrue();
});

test('OutputParser instance-specific error listeners work correctly', function (): void {
    $parser = new JsonOutputParser();

    $errorCalled = false;

    $parser->onError(function (OutputParserError $event) use ($parser, &$errorCalled): void {
        $errorCalled = true;
        expect($event->outputParser)->toBe($parser);
        expect($event->exception)->toBeInstanceOf(OutputParserException::class);
        expect($event->payload)->toBe('invalid json');
    });

    $pipeline = new Pipeline($parser);

    try {
        $pipeline->invoke('invalid json');
    } catch (OutputParserException) {
        // Expected
    }

    expect($errorCalled)->toBeTrue();
});

test('multiple OutputParser instances have separate listeners', function (): void {
    $parser1 = new JsonOutputParser();
    $parser2 = new JsonOutputParser();

    $parser1StartCalled = false;
    $parser1EndCalled = false;
    $parser2StartCalled = false;
    $parser2EndCalled = false;

    $parser1->onStart(function (OutputParserStart $event) use ($parser1, &$parser1StartCalled): void {
        expect($event->outputParser)->toBe($parser1);
        $parser1StartCalled = true;
    });

    $parser1->onEnd(function (OutputParserEnd $event) use ($parser1, &$parser1EndCalled): void {
        expect($event->outputParser)->toBe($parser1);
        $parser1EndCalled = true;
    });

    $parser2->onStart(function (OutputParserStart $event) use ($parser2, &$parser2StartCalled): void {
        expect($event->outputParser)->toBe($parser2);
        $parser2StartCalled = true;
    });

    $parser2->onEnd(function (OutputParserEnd $event) use ($parser2, &$parser2EndCalled): void {
        expect($event->outputParser)->toBe($parser2);
        $parser2EndCalled = true;
    });

    $pipeline1 = new Pipeline($parser1);
    $pipeline2 = new Pipeline($parser2);

    $result1 = $pipeline1->invoke('{"foo": "bar"}');
    $result2 = $pipeline2->invoke('{"baz": "qux"}');

    expect($result1)->toBeArray();
    expect($result2)->toBeArray();
    expect($parser1StartCalled)->toBeTrue();
    expect($parser1EndCalled)->toBeTrue();
    expect($parser2StartCalled)->toBeTrue();
    expect($parser2EndCalled)->toBeTrue();
});

test('OutputParser can chain multiple instance-specific listeners', function (): void {
    $parser = new JsonOutputParser();

    $callOrder = [];

    $parser
        ->onStart(function (OutputParserStart $event) use (&$callOrder): void {
            $callOrder[] = 'start1';
        })
        ->onStart(function (OutputParserStart $event) use (&$callOrder): void {
            $callOrder[] = 'start2';
        })
        ->onEnd(function (OutputParserEnd $event) use (&$callOrder): void {
            $callOrder[] = 'end1';
        })
        ->onEnd(function (OutputParserEnd $event) use (&$callOrder): void {
            $callOrder[] = 'end2';
        });

    $pipeline = new Pipeline($parser);
    $pipeline->invoke('{"foo": "bar"}');

    expect($callOrder)->toBe(['start1', 'start2', 'end1', 'end2']);
});
