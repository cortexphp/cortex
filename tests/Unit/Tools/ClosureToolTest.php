<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Tools;

use Cortex\Attributes\Tool;
use Cortex\Pipeline\Context;
use Cortex\Tools\ClosureTool;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Contracts\JsonSchema;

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

    expect($tool->schema())->toBeInstanceOf(JsonSchema::class);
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

    expect($tool->schema())->toBeInstanceOf(JsonSchema::class);
    expect($tool->name())->toBe('closure');
    expect($tool->description())->toBe('Multiply two numbers');
    expect($tool->invoke([
        'a' => 2,
        'b' => 2,
    ]))->toBe(4);
});

test('it can create a schema from a Closure with a tool helper function with context', function (): void {
    $tool = tool(
        'get_weather_for_location',
        'Get the weather for a location',
        /** @param string $location The location to get the weather for */
        function (string $location, RuntimeConfig $config): string {
            if ($config->context->get('unit') === 'metric') {
                return 'The weather in ' . $location . ' is 16°C';
            }

            return 'The weather in ' . $location . ' is 61°F';
        },
    );

    expect($tool->schema())->toBeInstanceOf(JsonSchema::class);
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

    $config = new RuntimeConfig(
        context: new Context([
            'unit' => 'metric',
        ]),
    );

    expect($tool->invoke([
        'location' => 'Manchester',
    ], $config))->toBe('The weather in Manchester is 16°C');

    $config->context->set('unit', 'imperial');

    expect($tool->invoke([
        'location' => 'Manchester',
    ], $config))->toBe('The weather in Manchester is 61°F');
});
