<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use DateTime;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\OutputParsers\JsonOutputToolsParser;

test('throws exception when input is string', function (): void {
    $parser = new JsonOutputToolsParser();

    expect(fn(): array => $parser->parse('invalid input'))
        ->toThrow(OutputParserException::class, 'Invalid input. Expected a ChatGeneration or ChatGenerationChunk, received: string');
});

test('throws exception when message has no tool calls', function (): void {
    $parser = new JsonOutputToolsParser();
    $message = new AssistantMessage(
        content: 'test',
        toolCalls: new ToolCallCollection(),
    );

    $generation = new ChatGeneration(
        message: $message,
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    expect(fn(): array => $parser->parse($generation))
        ->toThrow(OutputParserException::class, 'Invalid input. Expected a message with tool calls.');
});

test('returns single tool call arguments when singleToolCall is true', function (): void {
    $parser = new JsonOutputToolsParser(singleToolCall: true);

    $toolCall = new ToolCall(
        id: '1',
        function: new FunctionCall(
            name: 'test_function',
            arguments: [
                'key' => 'value',
            ],
        ),
    );

    $message = new AssistantMessage(
        content: 'test',
        toolCalls: new ToolCallCollection([$toolCall]),
    );

    $generation = new ChatGeneration(
        message: $message,
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    expect($parser->parse($generation))->toBe([
        'key' => 'value',
    ]);
});

test('returns specific tool call arguments when key is provided', function (): void {
    $parser = new JsonOutputToolsParser(key: 'specific_function');

    $toolCalls = [
        new ToolCall(
            id: '1',
            function: new FunctionCall(
                name: 'other_function',
                arguments: [
                    'other' => 'value',
                ],
            ),
        ),
        new ToolCall(
            id: '2',
            function: new FunctionCall(
                name: 'specific_function',
                arguments: [
                    'specific' => 'value',
                ],
            ),
        ),
    ];

    $message = new AssistantMessage(
        content: 'test',
        toolCalls: new ToolCallCollection($toolCalls),
    );

    $generation = new ChatGeneration(
        message: $message,
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    expect($parser->parse($generation))->toBe([
        'specific' => 'value',
    ]);
});

test('throws exception when specified key is not found', function (): void {
    $parser = new JsonOutputToolsParser(key: 'nonexistent');

    $toolCall = new ToolCall(
        id: '1',
        function: new FunctionCall(
            name: 'test_function',
            arguments: [
                'key' => 'value',
            ],
        ),
    );

    $message = new AssistantMessage(
        content: 'test',
        toolCalls: new ToolCallCollection([$toolCall]),
    );

    $generation = new ChatGeneration(
        message: $message,
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    expect(fn(): array => $parser->parse($generation))
        ->toThrow(OutputParserException::class, 'Tool call not found.');
});

test('returns all tool calls mapped by name when no key or singleToolCall specified', function (): void {
    $parser = new JsonOutputToolsParser();

    $toolCalls = [
        new ToolCall(
            id: '1',
            function: new FunctionCall(
                name: 'first_function',
                arguments: [
                    'first' => 'value1',
                ],
            ),
        ),
        new ToolCall(
            id: '2',
            function: new FunctionCall(
                name: 'second_function',
                arguments: [
                    'second' => 'value2',
                ],
            ),
        ),
    ];

    $message = new AssistantMessage(
        content: 'test',
        toolCalls: new ToolCallCollection($toolCalls),
    );

    $generation = new ChatGeneration(
        message: $message,
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    expect($parser->parse($generation))->toBe([
        'first_function' => [
            'first' => 'value1',
        ],
        'second_function' => [
            'second' => 'value2',
        ],
    ]);
});
