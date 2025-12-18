<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Compilers;

use Cortex\Prompts\Compilers\TextCompiler;

describe('TextCompiler', function (): void {
    test('it can compile a template with variables', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('Hello {name}, welcome to {place}!', [
            'name' => 'John',
            'place' => 'Paris',
        ]);

        expect($result)->toBe('Hello John, welcome to Paris!');
    });

    test('it leaves unmatched variables unchanged', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('Hello {name}, welcome to {place}!', [
            'name' => 'John',
        ]);

        expect($result)->toBe('Hello John, welcome to {place}!');
    });

    test('it handles empty variables array', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('Hello {name}!', []);

        expect($result)->toBe('Hello {name}!');
    });

    test('it handles string without variables', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('Hello world!', [
            'name' => 'John',
        ]);

        expect($result)->toBe('Hello world!');
    });

    test('it handles empty string', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('', [
            'name' => 'John',
        ]);

        expect($result)->toBe('');
    });

    test('it can find variables in a string', function (): void {
        $compiler = new TextCompiler();

        $variables = $compiler->variables('Hello {name}, welcome to {place}!');

        expect($variables)->toBe(['name', 'place']);
    });

    test('it returns empty array for string without variables', function (): void {
        $compiler = new TextCompiler();

        $variables = $compiler->variables('Hello world!');

        expect($variables)->toBe([]);
    });

    test('it handles duplicate variable names', function (): void {
        $compiler = new TextCompiler();

        $variables = $compiler->variables('Hello {name}, {name} again!');

        expect($variables)->toBe(['name']);
    });

    test('it handles empty string when finding variables', function (): void {
        $compiler = new TextCompiler();

        $variables = $compiler->variables('');

        expect($variables)->toBe([]);
    });

    test('it can compile with numeric values', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('I am {age} years old.', [
            'age' => 30,
        ]);

        expect($result)->toBe('I am 30 years old.');
    });

    test('it can compile with boolean values', function (): void {
        $compiler = new TextCompiler();

        $result = $compiler->compile('The value is {value}.', [
            'value' => true,
        ]);

        expect($result)->toBe('The value is 1.');
    });
});
