<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\OutputParsers;

use DateTime;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Exceptions\OutputParserException;
use Cortex\OutputParsers\XmlTagOutputParser;
use Cortex\LLM\Data\Messages\AssistantMessage;

test('it can parse xml tag content from a markdown formatted xml code block', function (): void {
    $parser = new XmlTagOutputParser();
    $output = <<<'OUTPUT'
        ```xml
        <think>
        I am thinking about the task
        </think>
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can parse xml tag content from a markdown formatted code block without language', function (): void {
    $parser = new XmlTagOutputParser();
    $output = <<<'OUTPUT'
        ```
        <think>
        I am thinking about the task
        </think>
        ```
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can parse xml tag content from a plain string', function (): void {
    $parser = new XmlTagOutputParser();
    $output = <<<'OUTPUT'
        <think>
        I am thinking about the task
        </think>
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can parse xml tag content with text before and after', function (): void {
    $parser = new XmlTagOutputParser();
    $output = <<<'OUTPUT'
        Some text before
        <think>
        I am thinking about the task
        </think>
        Some text after
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can parse specific tag when tagName is provided', function (): void {
    $parser = new XmlTagOutputParser(tagName: 'think');
    $output = <<<'OUTPUT'
        <other>Some other content</other>
        <think>I am thinking about the task</think>
        <another>More content</another>
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can parse content from AssistantMessage', function (): void {
    $parser = new XmlTagOutputParser();
    $message = new AssistantMessage(content: <<<'CONTENT'
        <think>
        I am thinking about the task
        </think>
        CONTENT);

    $generation = new ChatGeneration(
        message: $message,
        index: 0,
        createdAt: new DateTime(),
        finishReason: FinishReason::Stop,
    );

    $result = $parser->parse($generation);

    expect($result)->toBe('I am thinking about the task');
});

test('it throws exception when no xml tag content is found', function (): void {
    $parser = new XmlTagOutputParser();
    $output = 'Some text without any XML tags';

    expect(fn(): string => $parser->parse($output))
        ->toThrow(OutputParserException::class, 'Could not find any XML tag content in output.');
});

test('it throws exception when specific tag is not found', function (): void {
    $parser = new XmlTagOutputParser(tagName: 'missing');
    $output = '<think>Some content</think>';

    expect(fn(): string => $parser->parse($output))
        ->toThrow(OutputParserException::class, 'Could not find content between <missing> tags.');
});

test('it trims whitespace from extracted content', function (): void {
    $parser = new XmlTagOutputParser();
    $output = '<think>    I am thinking about the task    </think>';

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it provides appropriate format instructions', function (): void {
    $parser = new XmlTagOutputParser();
    expect($parser->formatInstructions())->toContain('Use XML tags to wrap your output');

    $parser = new XmlTagOutputParser(tagName: 'think');
    expect($parser->formatInstructions())->toContain('Use the <think> tag to wrap your output');
});

test('it can handle unclosed tags when streaming', function (): void {
    $parser = new XmlTagOutputParser();
    $output = '<think>I am thinking about the task';

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can handle unclosed tags with specific tag name when streaming', function (): void {
    $parser = new XmlTagOutputParser(tagName: 'think');
    $output = '<think>I am thinking about the task';

    $result = $parser->parse($output);

    expect($result)->toBe('I am thinking about the task');
});

test('it can be configured to reject unclosed tags', function (): void {
    $parser = new XmlTagOutputParser(allowUnclosedTags: false);
    $output = '<think>Some content without closing tag';

    expect(fn(): string => $parser->parse($output))
        ->toThrow(OutputParserException::class, 'Could not find any XML tag content in output.');
});

test('it can be configured to reject unclosed tags with specific tag name', function (): void {
    $parser = new XmlTagOutputParser(tagName: 'think', allowUnclosedTags: false);
    $output = '<think>Some content without closing tag';

    expect(fn(): string => $parser->parse($output))
        ->toThrow(OutputParserException::class, 'Could not find content between <think> tags.');
});

test('it prefers closed tags over unclosed tags', function (): void {
    $parser = new XmlTagOutputParser();
    $output = <<<'OUTPUT'
        <think>First incomplete thought
        <think>Complete thought</think>
        <think>Another incomplete thought
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('Complete thought');
});

test('it prefers closed tags over unclosed tags with specific tag name', function (): void {
    $parser = new XmlTagOutputParser(tagName: 'think');
    $output = <<<'OUTPUT'
        <think>First incomplete thought
        <think>Complete thought</think>
        <think>Another incomplete thought
        OUTPUT;

    $result = $parser->parse($output);

    expect($result)->toBe('Complete thought');
});
