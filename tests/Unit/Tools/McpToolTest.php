<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Tools;

use Cortex\Tools\McpTool;
use Cortex\Tools\ToolKits\McpToolKit;

test('it can create a schema from an MCP tool', function (): void {
    // $tool = new McpTool(
    //     name: 'tavily_search',
    //     server: 'tavily',
    // );

    $tool = new McpTool('echo');

    // dump($tool->schema()->toArray());
    // dump($tool->description());
    $result = $tool->invoke([
        'message' => 'foo',
    ]);

    dd($result);

    // dd(json_decode($result, true));

    // expect($tool->schema())->toBeInstanceOf(Schema::class);
    // expect($tool->name())->toBe('multiply');
    // expect($tool->description())->toBe('Multiply two numbers');
    // expect($tool->invoke([
    //     'a' => 2,
    //     'b' => 2,
    // ]))->toBe(4);

    // expect($tool->format())->toBe([
    //     'name' => 'multiply',
    //     'description' => 'Multiply two numbers',
    //     'parameters' => [
    //         'type' => 'object',
    //         'properties' => [
    //             'a' => [
    //                 'type' => 'integer',
    //                 'description' => 'The first number',
    //             ],
    //             'b' => [
    //                 'type' => 'integer',
    //                 'description' => 'The second number',
    //             ],
    //         ],
    //         'required' => ['a', 'b'],
    //     ],
    // ]);
})->todo();

test('it can create an MCP tool kit', function (): void {
    $kit = new McpToolKit();

    $tools = collect($kit->getTools());

    dd($tools->map(fn(McpTool $tool): array => [
        'name' => $tool->name(),
        // 'description' => $tool->description(),
        'schema' => $tool->schema()->toArray(),
    ])->all());
})->todo();
