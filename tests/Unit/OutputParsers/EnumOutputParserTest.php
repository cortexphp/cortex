<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use DateTime;
use BackedEnum;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\OutputParsers\EnumOutputParser;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\AssistantMessage;

test('throws exception when enum does not exist', function (): void {
    $parser = new EnumOutputParser('NonExistentEnum');

    expect(fn(): BackedEnum => $parser->parse('one'))
        ->toThrow(OutputParserException::class, 'Enum NonExistentEnum does not exist');
});

test('parses string input directly to enum', function (): void {
    $parser = new EnumOutputParser(TestEnum::class);

    $result = $parser->parse('one');

    expect($result)->toBe(TestEnum::One);
});

test('parses AssistantMessage content to enum', function (): void {
    $parser = new EnumOutputParser(TestEnum::class);
    $generation = new ChatGeneration(
        message: new AssistantMessage(content: 'two'),
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    $result = $parser->parse($generation);

    expect($result)->toBe(TestEnum::Two);
});

test('parses json output with class basename key', function (): void {
    $parser = new EnumOutputParser(TestEnum::class);
    $generation = new ChatGeneration(
        message: new AssistantMessage(content: json_encode([
            'TestEnum' => 'three',
        ])),
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    $result = $parser->parse($generation);

    expect($result)->toBe(TestEnum::Three);
});

test('throws exception when enum value not found in output', function (): void {
    $parser = new EnumOutputParser(TestEnum::class);

    expect(fn(): BackedEnum => $parser->parse('invalid'))
        ->toThrow(OutputParserException::class, 'Enum Cortex\Tests\Unit\OutputParsers\TestEnum not found in output');
});

test('throws exception when json output does not contain enum value', function (): void {
    $parser = new EnumOutputParser(TestEnum::class);
    $generation = new ChatGeneration(
        message: new AssistantMessage(content: json_encode([
            'OtherKey' => 'one',
        ])),
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    expect(fn(): BackedEnum => $parser->parse($generation))
        ->toThrow(OutputParserException::class, 'Enum Cortex\Tests\Unit\OutputParsers\TestEnum not found in output');
});

enum TestEnum: string
{
    case One = 'one';
    case Two = 'two';
    case Three = 'three';
}
