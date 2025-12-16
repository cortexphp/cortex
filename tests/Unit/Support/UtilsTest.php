<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Support;

use Cortex\Support\Utils;
use Cortex\Tools\SchemaTool;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\LLM;
use Cortex\Tools\ClosureTool;
use Cortex\LLM\Contracts\Tool;
use Illuminate\Support\Collection;
use Cortex\Exceptions\ContentException;
use Cortex\Exceptions\GenericException;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\LLM\Data\Messages\MessagePlaceholder;

describe('Utils', function (): void {
    describe('isLLMShortcut()', function (): void {
        test('it can detect an LLM shortcut', function (string $input, bool $expected): void {
            expect(Utils::isLLMShortcut($input))->toBe($expected);
        })->with([
            'openai/gpt-5' => [
                'input' => 'openai/gpt-5',
                'expected' => true,
            ],
            'ollama/gemma3:12b' => [
                'input' => 'ollama/gemma3:12b',
                'expected' => true,
            ],
            'invalid-provider/model' => [
                'input' => 'invalid-provider/model',
                'expected' => false,
            ],
            'no-separator' => [
                'input' => 'openai',
                'expected' => false,
            ],
            'empty-string' => [
                'input' => '',
                'expected' => false,
            ],
        ]);
    });

    describe('isPromptShortcut()', function (): void {
        test('it can detect a prompt shortcut', function (string $input, bool $expected): void {
            expect(Utils::isPromptShortcut($input))->toBe($expected);
        })->with([
            'mcp/driver' => [
                'input' => 'mcp/driver',
                'expected' => true,
            ],
            'blade/template' => [
                'input' => 'blade/template',
                'expected' => true,
            ],
            'langfuse/prompt' => [
                'input' => 'langfuse/prompt',
                'expected' => true,
            ],
            'invalid-factory/driver' => [
                'input' => 'invalid-factory/driver',
                'expected' => false,
            ],
            'no-separator' => [
                'input' => 'mcp',
                'expected' => false,
            ],
            'empty-string' => [
                'input' => '',
                'expected' => false,
            ],
        ]);
    });

    describe('llm()', function (): void {
        test('can convert string to llm', function (string $input, string $instance, ModelProvider $provider, string $model): void {
            expect(Utils::isLLMShortcut($input))->toBeTrue();

            $llm = Utils::llm($input)->ignoreFeatures();

            expect($llm)->toBeInstanceOf($instance)
                ->and($llm->getModelProvider())->toBe($provider)
                ->and($llm->getModel())->toBe($model);
        })->with([
            'openai/gpt-5' => [
                'input' => 'openai/gpt-5',
                'instance' => OpenAIChat::class,
                'provider' => ModelProvider::OpenAI,
                'model' => 'gpt-5',
            ],
            'ollama/gemma3:12b' => [
                'input' => 'ollama/gemma3:12b',
                'instance' => OpenAIChat::class,
                'provider' => ModelProvider::Ollama,
                'model' => 'gemma3:12b',
            ],
            'xai/grok-2-1212' => [
                'input' => 'xai/grok-2-1212',
                'instance' => OpenAIChat::class,
                'provider' => ModelProvider::XAI,
                'model' => 'grok-2-1212',
            ],
            'gemini/gemini-2.5-pro-preview-tts' => [
                'input' => 'gemini/gemini-2.5-pro-preview-tts',
                'instance' => OpenAIChat::class,
                'provider' => ModelProvider::Gemini,
                'model' => 'gemini-2.5-pro-preview-tts',
            ],
            'anthropic/claude-3-7-sonnet-20250219' => [
                'input' => 'anthropic/claude-3-7-sonnet-20250219',
                'instance' => AnthropicChat::class,
                'provider' => ModelProvider::Anthropic,
                'model' => 'claude-3-7-sonnet-20250219',
            ],
        ]);

        test('it can convert provider string without model', function (): void {
            $llm = Utils::llm('openai')->ignoreFeatures();

            expect($llm)->toBeInstanceOf(OpenAIChat::class);
        });

        test('it returns LLM instance if already an LLM instance', function (): void {
            $llmInstance = Utils::llm('openai')->ignoreFeatures();

            $result = Utils::llm($llmInstance);

            expect($result)->toBe($llmInstance);
        });

        test('it can handle null provider', function (): void {
            $llm = Utils::llm(null);

            expect($llm)->toBeInstanceOf(LLM::class);
        });
    });

    describe('replaceVariables()', function (): void {
        test('it can replace variables in a string', function (): void {
            $result = Utils::replaceVariables('Hello {name}, welcome to {place}!', [
                'name' => 'John',
                'place' => 'Paris',
            ]);

            expect($result)->toBe('Hello John, welcome to Paris!');
        });

        test('it leaves unmatched variables unchanged', function (): void {
            $result = Utils::replaceVariables('Hello {name}, welcome to {place}!', [
                'name' => 'John',
            ]);

            expect($result)->toBe('Hello John, welcome to {place}!');
        });

        test('it handles empty variables array', function (): void {
            $result = Utils::replaceVariables('Hello {name}!', []);

            expect($result)->toBe('Hello {name}!');
        });

        test('it handles string without variables', function (): void {
            $result = Utils::replaceVariables('Hello world!', [
                'name' => 'John',
            ]);

            expect($result)->toBe('Hello world!');
        });
    });

    describe('findVariables()', function (): void {
        test('it can find variables in a string', function (): void {
            $variables = Utils::findVariables('Hello {name}, welcome to {place}!');

            expect($variables)->toBe(['name', 'place']);
        });

        test('it returns empty array for string without variables', function (): void {
            $variables = Utils::findVariables('Hello world!');

            expect($variables)->toBe([]);
        });

        test('it handles duplicate variable names', function (): void {
            $variables = Utils::findVariables('Hello {name}, {name} again!');

            expect($variables)->toBe(['name', 'name']);
        });

        test('it handles empty string', function (): void {
            $variables = Utils::findVariables('');

            expect($variables)->toBe([]);
        });
    });

    describe('toToolCollection()', function (): void {
        test('it can convert Tool instances to collection', function (): void {
            $tool = new ClosureTool(fn(): string => 'test');

            $collection = Utils::toToolCollection([$tool]);

            expect($collection)->toBeInstanceOf(Collection::class)
                ->and($collection->count())->toBe(1)
                ->and($collection->first())->toBeInstanceOf(Tool::class);
        });

        test('it can convert Closure to ClosureTool', function (): void {
            $closure = fn(): string => 'test';

            $collection = Utils::toToolCollection([$closure]);

            expect($collection)->toBeInstanceOf(Collection::class)
                ->and($collection->first())->toBeInstanceOf(ClosureTool::class);
        });

        test('it can convert ObjectSchema to SchemaTool', function (): void {
            $schema = Schema::object()->properties(
                Schema::string('name')->required(),
            );

            $collection = Utils::toToolCollection([$schema]);

            expect($collection)->toBeInstanceOf(Collection::class)
                ->and($collection->first())->toBeInstanceOf(SchemaTool::class);
        });

        test('it throws exception for invalid tool type', function (): void {
            expect(fn(): Collection => Utils::toToolCollection([123]))
                ->toThrow(GenericException::class, 'Invalid tool');
        });

        test('it handles empty array', function (): void {
            $collection = Utils::toToolCollection([]);

            expect($collection)->toBeInstanceOf(Collection::class)
                ->and($collection->isEmpty())->toBeTrue();
        });
    });

    describe('toMessageCollection()', function (): void {
        test('it can convert string to MessageCollection', function (): void {
            $collection = Utils::toMessageCollection('Hello world');

            expect($collection)->toBeInstanceOf(MessageCollection::class)
                ->and($collection->count())->toBe(1)
                ->and($collection->first())->toBeInstanceOf(UserMessage::class);
        });

        test('it returns MessageCollection if already a MessageCollection', function (): void {
            $original = new MessageCollection([new UserMessage('Hello')]);

            $result = Utils::toMessageCollection($original);

            expect($result)->toBe($original);
        });

        test('it can convert single Message to MessageCollection', function (): void {
            $message = new UserMessage('Hello');

            $collection = Utils::toMessageCollection($message);

            expect($collection)->toBeInstanceOf(MessageCollection::class)
                ->and($collection->count())->toBe(1)
                ->and($collection->first())->toBe($message);
        });

        test('it can convert array of messages to MessageCollection', function (): void {
            $messages = [
                new UserMessage('Hello'),
                new SystemMessage('You are a helper.'),
            ];

            $collection = Utils::toMessageCollection($messages);

            expect($collection)->toBeInstanceOf(MessageCollection::class)
                ->and($collection->count())->toBe(2);
        });

        test('it can convert array with MessagePlaceholder', function (): void {
            $messages = [
                new UserMessage('Hello'),
                new MessagePlaceholder('user_name'),
            ];

            $collection = Utils::toMessageCollection($messages);

            expect($collection)->toBeInstanceOf(MessageCollection::class)
                ->and($collection->count())->toBe(2);
        });
    });

    describe('isUrl()', function (): void {
        test('it can detect valid URLs', function (string $url, bool $expected): void {
            expect(Utils::isUrl($url))->toBe($expected);
        })->with([
            'http-url' => [
                'url' => 'http://example.com',
                'expected' => true,
            ],
            'https-url' => [
                'url' => 'https://example.com',
                'expected' => true,
            ],
            'url-with-path' => [
                'url' => 'https://example.com/path',
                'expected' => true,
            ],
            'url-with-query' => [
                'url' => 'https://example.com?foo=bar',
                'expected' => true,
            ],
            'not-url' => [
                'url' => 'not-a-url',
                'expected' => false,
            ],
            'empty-string' => [
                'url' => '',
                'expected' => false,
            ],
        ]);
    });

    describe('isDataUrl()', function (): void {
        test('it can detect data URLs with data: prefix', function (): void {
            expect(Utils::isDataUrl('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))->toBeTrue();
        });

        test('it returns false for non-data URLs', function (): void {
            expect(Utils::isDataUrl('https://example.com'))->toBeFalse();
            expect(Utils::isDataUrl('not-a-data-url'))->toBeFalse();
        });

        test('it returns true for empty string (valid base64)', function (): void {
            // Empty string is technically valid base64 (decodes to empty and encodes back to empty)
            expect(Utils::isDataUrl(''))->toBeTrue();
        });
    });

    describe('resolveMimeType()', function (): void {
        test('it throws exception for invalid content', function (): void {
            expect(fn(): string => Utils::resolveMimeType('invalid-content'))
                ->toThrow(ContentException::class, 'Invalid content.');
        });

        test('it can resolve mime type from data URL', function (): void {
            $dataUrl = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

            $mimeType = Utils::resolveMimeType($dataUrl);

            expect($mimeType)->toBe('image/png');
        });
    });
});
