<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Tools;

use Cortex\Attributes\Tool;
use Cortex\Tools\ClosureTool;
use Cortex\JsonSchema\Contracts\Schema;

use function Cortex\Support\tool;

test('it can create a schema from a Closure with a Tool attribute', function (): void {
    $multiply = #[Tool(name: 'multiply', description: 'Multiply two numbers')]
    /**
     * @param int $a The first number
     * @param int $b The second number
     */
    function (
        int $a,
        int $b,
    ): int {
        return $a * $b;
    };

    $tool = new ClosureTool($multiply);

    expect($tool->schema())->toBeInstanceOf(Schema::class);
    expect($tool->name())->toBe('multiply');
    expect($tool->description())->toBe('Multiply two numbers');
    expect($tool->invoke([
        'a' => 2,
        'b' => 2,
    ]))->toBe(4);

    expect($tool->format())->toBe([
        'name' => 'multiply',
        'description' => 'Multiply two numbers',
        'parameters' => [
            'type' => 'object',
            'properties' => [
                'a' => [
                    'type' => 'integer',
                    'description' => 'The first number',
                ],
                'b' => [
                    'type' => 'integer',
                    'description' => 'The second number',
                ],
            ],
            'required' => ['a', 'b'],
        ],
    ]);
});

test('it can create a schema from a Closure with a basic docblock', function (): void {
    /** Multiply two numbers */
    $multiply = function (int $a, int $b): int {
        return $a * $b;
    };

    $tool = new ClosureTool($multiply);

    expect($tool->schema())->toBeInstanceOf(Schema::class);
    expect($tool->name())->toBe('closure');
    expect($tool->description())->toBe('Multiply two numbers');
    expect($tool->invoke([
        'a' => 2,
        'b' => 2,
    ]))->toBe(4);
});

test('it can create a schema from a Closure with a tool helper function', function (): void {
    $tool = tool(
        'get_weather_for_location',
        'Get the weather for a location',
        /** @param string $location The location to get the weather for */
        fn(string $location): string => 'The weather in ' . $location . ' is rainy',
    );

    expect($tool->schema())->toBeInstanceOf(Schema::class);
    expect($tool->name())->toBe('get_weather_for_location');
    expect($tool->description())->toBe('Get the weather for a location');
    expect($tool->format())->toBe([
        'name' => 'get_weather_for_location',
        'description' => 'Get the weather for a location',
        'parameters' => [
            'type' => 'object',
            'properties' => [
                'location' => [
                    'type' => 'string',
                    'description' => 'The location to get the weather for',
                ],
            ],
            'required' => ['location'],
        ],
    ]);

    expect($tool->invoke([
        'location' => 'Manchester',
    ]))->toBe('The weather in Manchester is rainy');
});
