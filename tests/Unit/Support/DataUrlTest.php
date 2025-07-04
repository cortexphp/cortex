<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Support;

use Cortex\Support\DataUrl;
use InvalidArgumentException;

describe('parse', function (): void {
    test('can parse basic text data url', function (): void {
        $result = DataUrl::parse('data:,A%20brief%20note');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('US-ASCII');
        expect($result->isBase64())->toBeFalse();
        expect($result->getData())->toBe('A brief note');
    });

    test('can parse data url with explicit media type', function (): void {
        $result = DataUrl::parse('data:text/html,<h1>Hello</h1>');

        expect($result->getMediaType())->toBe('text/html');
        expect($result->getType())->toBe('text');
        expect($result->getSubtype())->toBe('html');
        expect($result->getData())->toBe('<h1>Hello</h1>');
    });

    test('can parse data url with charset parameter', function (): void {
        $result = DataUrl::parse('data:text/plain;charset=utf-8,Hello%20World');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('utf-8');
        expect($result->getData())->toBe('Hello World');
    });

    test('can parse data url with multiple parameters', function (): void {
        $result = DataUrl::parse('data:text/plain;charset=utf-8;foo=bar,Hello');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getParameters())->toBe([
            'charset' => 'utf-8',
            'foo' => 'bar',
        ]);
        expect($result->getParameter('charset'))->toBe('utf-8');
        expect($result->getParameter('foo'))->toBe('bar');
        expect($result->getParameter('missing'))->toBeNull();
        expect($result->getParameter('missing', 'default'))->toBe('default');
    });

    test('can parse base64 encoded data url', function (): void {
        $result = DataUrl::parse('data:text/plain;base64,SGVsbG8gV29ybGQ=');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->isBase64())->toBeTrue();
        expect($result->getRawData())->toBe('SGVsbG8gV29ybGQ=');
        expect($result->getData())->toBe('Hello World');
    });

    test('can parse base64 encoded data url with parameters', function (): void {
        $result = DataUrl::parse('data:text/plain;charset=utf-8;base64,SGVsbG8gV29ybGQ=');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('utf-8');
        expect($result->isBase64())->toBeTrue();
        expect($result->getData())->toBe('Hello World');
    });

    test('can parse image data url from RFC example', function (): void {
        $base64Data = 'R0lGODdhMAAwAPAAAAAAAP///ywAAAAAMAAwAAACOIyPqcvt3wCcDkiLc7C0qwyGHhSWpjQu5yqmCYsapyuvUUlvONmOZtfzgFzByTB10QgxOR0TqBQejhRNzOfkVJ+5YiUqrXF5Y5lKh/DeuNcP5yLWGsEbtLiOSpa/TPg7JpJHxyendzWTBfX0cxOnKPjgBzi4diinWGdkF8kjdfnycQZXZeYGejmJlZeGl9i2icVqaNVailT6F5iJ90m6mvuTS4OK05M0vDk0Q4XUtwvKOzrcd3iq9uisF81M1OIcR7lEewwcLp7tuNNkM3uNna3F2JQFo97Vriy/Xl4/f1cf5VWzXyym7PHhhx4dbgYKAAA7';
        $result = DataUrl::parse('data:image/gif;base64,' . $base64Data);

        expect($result->getMediaType())->toBe('image/gif');
        expect($result->getType())->toBe('image');
        expect($result->getSubtype())->toBe('gif');
        expect($result->isBase64())->toBeTrue();
        expect($result->getRawData())->toBe($base64Data);
    });

    test('can parse greek characters example from RFC', function (): void {
        $result = DataUrl::parse('data:text/plain;charset=iso-8859-7,%be%fg%be');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('iso-8859-7');
        expect($result->getRawData())->toBe('%be%fg%be');
    });

    test('handles shorthand charset without media type', function (): void {
        $result = DataUrl::parse('data:;charset=utf-8,Hello');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('utf-8');
        expect($result->getData())->toBe('Hello');
    });

    test('handles empty data', function (): void {
        $result = DataUrl::parse('data:,');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('US-ASCII');
        expect($result->getData())->toBe('');
    });

    test('throws exception for invalid data url without prefix', function (): void {
        expect(fn(): DataUrl => DataUrl::parse('text/plain,hello'))
            ->toThrow(InvalidArgumentException::class, 'Invalid data URL: must start with "data:"');
    });

    test('throws exception for invalid data url without comma', function (): void {
        expect(fn(): DataUrl => DataUrl::parse('data:text/plain'))
            ->toThrow(InvalidArgumentException::class, 'Invalid data URL: missing comma separator');
    });

    test('throws exception for invalid base64 data', function (): void {
        $result = DataUrl::parse('data:text/plain;base64,invalid!!!base64');

        expect(fn(): string => $result->getData())
            ->toThrow(InvalidArgumentException::class, 'Invalid base64 data');
    });
});

describe('create', function (): void {
    test('can create basic text data url', function (): void {
        $result = DataUrl::create('Hello World');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getData())->toBe('Hello World');
        expect($result->toString())->toBe('data:text/plain,Hello%20World');
    });

    test('can create data url with custom media type', function (): void {
        $result = DataUrl::create('<h1>Hello</h1>', 'text/html');

        expect($result->getMediaType())->toBe('text/html');
        expect($result->getData())->toBe('<h1>Hello</h1>');
        expect($result->toString())->toBe('data:text/html,%3Ch1%3EHello%3C%2Fh1%3E');
    });

    test('can create data url with parameters', function (): void {
        $result = DataUrl::create('Hello', 'text/plain', [
            'charset' => 'utf-8',
        ]);

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('utf-8');
        expect($result->toString())->toBe('data:text/plain;charset=utf-8,Hello');
    });

    test('can create base64 encoded data url', function (): void {
        $result = DataUrl::create('Hello World', 'text/plain', [], true);

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->isBase64())->toBeTrue();
        expect($result->getData())->toBe('Hello World');
        expect($result->toString())->toBe('data:text/plain;base64,SGVsbG8gV29ybGQ=');
    });

    test('can create data url with special characters', function (): void {
        $data = "Hello\nWorld\t!@#$%^&*()";
        $result = DataUrl::create($data);

        expect($result->getData())->toBe($data);
        expect($result->toString())->toContain('data:text/plain,Hello%0A');
    });

    test('encodes unsafe characters properly', function (): void {
        $result = DataUrl::create('Hello <>&"', 'text/plain');

        expect($result->getRawData())->toBe('Hello%20%3C%3E%26%22');
        expect($result->getData())->toBe('Hello <>&"');
    });

    test('preserves safe characters', function (): void {
        $result = DataUrl::create('Hello-World_123.txt~', 'text/plain');

        expect($result->getRawData())->toBe('Hello-World_123.txt~');
        expect($result->getData())->toBe('Hello-World_123.txt~');
    });

    test('encodes reserved characters per RFC 3986', function (): void {
        $result = DataUrl::create('Hello, World!', 'text/plain');

        expect($result->getRawData())->toBe('Hello%2C%20World%21');
        expect($result->getData())->toBe('Hello, World!');
    });
});

describe('round trip', function (): void {
    test('can parse and recreate simple data url', function (): void {
        $original = 'data:text/plain,Hello%20World';
        $result = DataUrl::parse($original);

        expect($result->toString())->toBe($original);
    });

    test('can parse and recreate data url with parameters', function (): void {
        $original = 'data:text/plain;charset=utf-8,Hello';
        $result = DataUrl::parse($original);

        expect($result->toString())->toBe($original);
    });

    test('can parse and recreate base64 data url', function (): void {
        $original = 'data:text/plain;base64,SGVsbG8gV29ybGQ=';
        $result = DataUrl::parse($original);

        expect($result->toString())->toBe($original);
    });

    test('can create and parse back', function (): void {
        $data = 'Hello World!';
        $created = DataUrl::create($data, 'text/plain', [
            'charset' => 'utf-8',
        ]);
        $parsed = DataUrl::parse($created->toString());

        expect($parsed->getData())->toBe($data);
        expect($parsed->getMediaType())->toBe('text/plain');
        expect($parsed->getCharset())->toBe('utf-8');
    });

    test('can create base64 and parse back', function (): void {
        $data = "Binary\x00\x01\x02data";
        $created = DataUrl::create($data, 'application/octet-stream', [], true);
        $parsed = DataUrl::parse($created->toString());

        expect($parsed->getData())->toBe($data);
        expect($parsed->isBase64())->toBeTrue();
    });
});

describe('getters', function (): void {
    test('getType returns main type', function (): void {
        $result = DataUrl::parse('data:image/png,data');

        expect($result->getType())->toBe('image');
    });

    test('getSubtype returns subtype', function (): void {
        $result = DataUrl::parse('data:image/png,data');

        expect($result->getSubtype())->toBe('png');
    });

    test('getSubtype returns empty string for type without slash', function (): void {
        $result = DataUrl::parse('data:application,data');

        expect($result->getSubtype())->toBe('');
    });

    test('getParameters returns all parameters', function (): void {
        $result = DataUrl::parse('data:text/plain;charset=utf-8;boundary=123,data');

        expect($result->getParameters())->toBe([
            'charset' => 'utf-8',
            'boundary' => '123',
        ]);
    });

    test('getRawData returns encoded data', function (): void {
        $result = DataUrl::parse('data:text/plain,Hello%20World');

        expect($result->getRawData())->toBe('Hello%20World');
    });

    test('getData returns decoded data', function (): void {
        $result = DataUrl::parse('data:text/plain,Hello%20World');

        expect($result->getData())->toBe('Hello World');
    });
});

describe('edge cases', function (): void {
    test('handles parameters with spaces', function (): void {
        $result = DataUrl::parse('data:text/plain; charset = utf-8 ,Hello');

        expect($result->getParameter('charset'))->toBe('utf-8');
    });

    test('handles empty parameter value', function (): void {
        $result = DataUrl::parse('data:text/plain;empty=,Hello');

        expect($result->getParameter('empty'))->toBe('');
    });

    test('ignores malformed parameters', function (): void {
        $result = DataUrl::parse('data:text/plain;noequals;charset=utf-8,Hello');

        expect($result->getParameter('noequals'))->toBeNull();
        expect($result->getParameter('charset'))->toBe('utf-8');
    });

    test('handles case sensitivity in media type', function (): void {
        $result = DataUrl::parse('data:TEXT/PLAIN,Hello');

        expect($result->getMediaType())->toBe('TEXT/PLAIN');
        expect($result->getType())->toBe('TEXT');
        expect($result->getSubtype())->toBe('PLAIN');
    });

    test('defaults are applied correctly for minimal data url', function (): void {
        $result = DataUrl::parse('data:,');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getParameters())->toBe([
            'charset' => 'US-ASCII',
        ]);
        expect($result->isBase64())->toBeFalse();
        expect($result->getData())->toBe('');
    });
});

describe('MDN compliance', function (): void {
    test('handles MDN example 1 - basic text with comma and space', function (): void {
        $result = DataUrl::parse('data:,Hello%2C%20World%21');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->getCharset())->toBe('US-ASCII');
        expect($result->getData())->toBe('Hello, World!');

        // Test round-trip
        $created = DataUrl::create('Hello, World!');
        expect($created->toString())->toBe('data:text/plain,Hello%2C%20World%21');
    });

    test('handles MDN example 2 - base64 encoded', function (): void {
        $result = DataUrl::parse('data:text/plain;base64,SGVsbG8sIFdvcmxkIQ==');

        expect($result->getMediaType())->toBe('text/plain');
        expect($result->isBase64())->toBeTrue();
        expect($result->getData())->toBe('Hello, World!');

        // Test round-trip
        $created = DataUrl::create('Hello, World!', 'text/plain', [], true);
        expect($created->toString())->toBe('data:text/plain;base64,SGVsbG8sIFdvcmxkIQ==');
    });

    test('handles MDN example 3 - HTML with encoded tags', function (): void {
        $result = DataUrl::parse('data:text/html,%3Ch1%3EHello%2C%20World%21%3C%2Fh1%3E');

        expect($result->getMediaType())->toBe('text/html');
        expect($result->getData())->toBe('<h1>Hello, World!</h1>');

        // Test round-trip
        $created = DataUrl::create('<h1>Hello, World!</h1>', 'text/html');
        expect($created->toString())->toBe('data:text/html,%3Ch1%3EHello%2C%20World%21%3C%2Fh1%3E');
    });

    test('handles MDN script example', function (): void {
        $result = DataUrl::parse('data:text/html,%3Cscript%3Ealert%28%27hi%27%29%3B%3C%2Fscript%3E');

        expect($result->getMediaType())->toBe('text/html');
        expect($result->getData())->toBe("<script>alert('hi');</script>");
    });

    test('encodes all RFC 3986 reserved characters', function (): void {
        // RFC 3986 reserved characters: ! * ' ( ) ; : @ & = + $ , / ? # [ ]
        $reserved = "!*'();:@&=+$,/?#[]";
        $result = DataUrl::create($reserved);

        expect($result->getRawData())->toBe('%21%2A%27%28%29%3B%3A%40%26%3D%2B%24%2C%2F%3F%23%5B%5D');
        expect($result->getData())->toBe($reserved);
    });

    test('handles query-like data correctly', function (): void {
        $result = DataUrl::parse('data:text/html,lots%20of%20text%E2%80%A6%3Cp%3E%3Ca%20name%3D%22bottom%22%3Ebottom%3C%2Fa%3E%3Farg%3Dval%3C%2Fp%3E');

        expect($result->getData())->toBe('lots of text…<p><a name="bottom">bottom</a>?arg=val</p>');
    });
});
