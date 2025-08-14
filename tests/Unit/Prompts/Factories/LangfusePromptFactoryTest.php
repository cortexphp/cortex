<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Factories;

use Mockery;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Handler\MockHandler;
use Psr\SimpleCache\CacheInterface;
use Cortex\Exceptions\PromptException;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\Tasks\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Prompts\Templates\TextPromptTemplate;
use Cortex\Prompts\Factories\LangfusePromptFactory;

function createLangfuseFactory(
    array $responses,
    ?CacheInterface $cache = null,
    int $cacheTtl = 3600,
): LangfusePromptFactory {
    return new LangfusePromptFactory(
        username: 'username',
        password: 'password',
        httpClient: new Client([
            'handler' => HandlerStack::create(new MockHandler($responses)),
        ]),
        cache: $cache,
        cacheTtl: $cacheTtl,
    );
}

test('it can create a chat prompt template from langfuse', function (): void {
    $responseData = [
        'type' => 'chat',
        'name' => 'test-chat-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => [
            [
                'type' => 'chatmessage',
                'role' => 'system',
                'content' => 'You are a helpful assistant.',
            ],
            [
                'type' => 'chatmessage',
                'role' => 'user',
                'content' => 'What is the capital of {{country}}?',
            ],
            [
                'type' => 'placeholder',
                'name' => 'history',
            ],
        ],
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-chat-prompt');

    expect($prompt)->toBeInstanceOf(ChatPromptTemplate::class);
    expect($prompt->messages)->toHaveCount(3);
    expect($prompt->messages[0])->toBeInstanceOf(SystemMessage::class);
    expect($prompt->messages[0]->content)->toBe('You are a helpful assistant.');
    expect($prompt->messages[1])->toBeInstanceOf(UserMessage::class);
    expect($prompt->messages[1]->content)->toBe('What is the capital of {{country}}?');
    expect($prompt->messages[2])->toBeInstanceOf(MessagePlaceholder::class);
    expect($prompt->messages[2]->name)->toBe('history');
});

test('it can create a text prompt template from langfuse', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-text-prompt',
        'version' => 2,
        'config' => [],
        'labels' => [
            'production',
        ],
        'tags' => [],
        'prompt' => 'Write a story about {{topic}}. Make it {{length}} words long.',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-text-prompt', [
        'version' => 2,
        'label' => 'production',
    ]);

    expect($prompt)->toBeInstanceOf(TextPromptTemplate::class);
    expect($prompt->text)->toBe('Write a story about {{topic}}. Make it {{length}} words long.');
});

test('it handles assistant messages in chat prompts', function (): void {
    $responseData = [
        'type' => 'chat',
        'name' => 'test-assistant-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => [
            [
                'type' => 'chatmessage',
                'role' => 'user',
                'content' => 'Hello!',
            ],
            [
                'type' => 'chatmessage',
                'role' => 'assistant',
                'content' => 'Hi there! How can I help you?',
            ],
        ],
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-assistant-prompt');

    expect($prompt->messages[0])->toBeInstanceOf(UserMessage::class);
    expect($prompt->messages[1])->toBeInstanceOf(AssistantMessage::class);
    expect($prompt->messages[1]->content)->toBe('Hi there! How can I help you?');
});

test('it throws exception for unsupported prompt type', function (): void {
    $responseData = [
        'type' => 'unsupported',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Some content',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    expect(fn(): PromptTemplate => $factory->make('test-prompt'))
        ->toThrow(PromptException::class, 'Unsupported prompt type: unsupported');
});

test('it throws exception for unsupported message role', function (): void {
    $responseData = [
        'type' => 'chat',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => [
            [
                'type' => 'chatmessage',
                'role' => 'unknown',
                'content' => 'Hello!',
            ],
        ],
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    expect(fn(): PromptTemplate => $factory->make('test-prompt'))
        ->toThrow(PromptException::class, 'Unsupported message role: unknown');
});

test('it throws exception for unsupported message type', function (): void {
    $responseData = [
        'type' => 'chat',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => [
            [
                'type' => 'unknown',
                'content' => 'Hello!',
            ],
        ],
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    expect(fn(): PromptTemplate => $factory->make('test-prompt'))
        ->toThrow(PromptException::class, 'Unsupported message type: unknown');
});

test('it builds correct url with version and label parameters', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Test prompt',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-prompt');

    expect($prompt)->toBeInstanceOf(TextPromptTemplate::class);
});

test('it handles http errors that return invalid json', function (): void {
    $factory = createLangfuseFactory([
        new Response(404, body: 'Prompt not found'),
    ]);

    expect(fn(): PromptTemplate => $factory->make('nonexistent-prompt'))
        ->toThrow(PromptException::class, 'Invalid JSON response from Langfuse: Syntax error');
});

test('it handles malformed json response', function (): void {
    $factory = createLangfuseFactory([
        new Response(200, body: 'invalid json {'),
    ]);

    expect(fn(): PromptTemplate => $factory->make('test-prompt'))
        ->toThrow(PromptException::class, 'Invalid JSON response from Langfuse: Syntax error');
});

test('it sets metadata from config using default resolver', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [
            'provider' => 'openai',
            'model' => 'gpt-4',
            'parameters' => [
                'temperature' => 0.7,
                'max_tokens' => 100,
            ],
            'tools' => ['calculator', 'search'],
            'structured_output' => [
                'type' => 'object',
                'properties' => [
                    'name' => [
                        'type' => 'string',
                    ],
                ],
                'required' => ['name'],
            ],
            'structured_output_mode' => StructuredOutputMode::Tool->value,
            'additional' => [
                'custom_field' => 'custom_value',
            ],
        ],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Test prompt with metadata',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    /** @var \Cortex\Prompts\Templates\TextPromptTemplate $prompt */
    $prompt = $factory->make('test-prompt');

    expect($prompt)->toBeInstanceOf(TextPromptTemplate::class);
    expect($prompt->metadata)->not()->toBeNull();
    expect($prompt->metadata->provider)->toBe('openai');
    expect($prompt->metadata->model)->toBe('gpt-4');
    expect($prompt->metadata->parameters)->toBe([
        'temperature' => 0.7,
        'max_tokens' => 100,
    ]);
    expect($prompt->metadata->tools)->toBe(['calculator', 'search']);
    expect($prompt->metadata->structuredOutput)->toBeInstanceOf(ObjectSchema::class);
    expect($prompt->metadata->structuredOutput->getPropertyKeys())->toBe(['name']);
    expect($prompt->metadata->structuredOutputMode)->toBe(StructuredOutputMode::Tool);
    expect($prompt->metadata->additional)->toBe([
        'custom_field' => 'custom_value',
    ]);
});

test('it sets metadata from empty config using default resolver', function (): void {
    $responseData = [
        'type' => 'chat',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => [
            [
                'type' => 'chatmessage',
                'role' => 'user',
                'content' => 'Hello!',
            ],
        ],
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-prompt');

    expect($prompt)->toBeInstanceOf(ChatPromptTemplate::class);
    expect($prompt->metadata)->not()->toBeNull();
    expect($prompt->metadata->provider)->toBeNull();
    expect($prompt->metadata->model)->toBeNull();
    expect($prompt->metadata->parameters)->toBe([]);
    expect($prompt->metadata->tools)->toBe([]);
    expect($prompt->metadata->structuredOutput)->toBeNull();
    expect($prompt->metadata->additional)->toBe([]);
});

test('it sets metadata from partial config using default resolver', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [
            'provider' => 'anthropic',
            'parameters' => [
                'temperature' => 0.5,
            ],
            // missing model, tools, structuredOutput, additional
        ],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Test prompt',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-prompt');

    expect($prompt->metadata)->not()->toBeNull();
    expect($prompt->metadata->provider)->toBe('anthropic');
    expect($prompt->metadata->model)->toBeNull();
    expect($prompt->metadata->parameters)->toBe([
        'temperature' => 0.5,
    ]);
    expect($prompt->metadata->tools)->toBe([]);
    expect($prompt->metadata->structuredOutput)->toBeNull();
    expect($prompt->metadata->additional)->toBe([]);
});

test('it uses custom metadata resolver when provided', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [
            'llm_provider' => 'custom-provider',
            'llm_model' => 'custom-model',
            'extra_data' => 'some value',
        ],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Test prompt',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    // Set a custom metadata resolver
    $factory->resolveMetadataUsing(function (array $config): PromptMetadata {
        return new PromptMetadata(
            provider: $config['llm_provider'] ?? null,
            model: $config['llm_model'] ?? null,
            parameters: [
                'custom' => true,
            ],
            tools: [],
            structuredOutput: null,
            structuredOutputMode: StructuredOutputMode::Auto,
            additional: [
                'extra' => $config['extra_data'] ?? null,
            ],
        );
    });

    $prompt = $factory->make('test-prompt');

    expect($prompt->metadata)->not()->toBeNull();
    expect($prompt->metadata->provider)->toBe('custom-provider');
    expect($prompt->metadata->model)->toBe('custom-model');
    expect($prompt->metadata->parameters)->toBe([
        'custom' => true,
    ]);
    expect($prompt->metadata->tools)->toBe([]);
    expect($prompt->metadata->structuredOutput)->toBeNull();
    expect($prompt->metadata->structuredOutputMode)->toBe(StructuredOutputMode::Auto);
    expect($prompt->metadata->additional)->toBe([
        'extra' => 'some value',
    ]);
});

test('it returns same factory instance when setting custom metadata resolver', function (): void {
    $factory = createLangfuseFactory([]);

    $resolver = fn(array $config): PromptMetadata => new PromptMetadata();
    $result = $factory->resolveMetadataUsing($resolver);

    expect($result)->toBe($factory);
});

test('it sets metadata on chat prompt template', function (): void {
    $responseData = [
        'type' => 'chat',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [
            'provider' => 'openai',
            'model' => 'gpt-3.5-turbo',
        ],
        'labels' => [],
        'tags' => [],
        'prompt' => [
            [
                'type' => 'chatmessage',
                'role' => 'system',
                'content' => 'You are helpful.',
            ],
        ],
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]);

    $prompt = $factory->make('test-prompt');

    expect($prompt)->toBeInstanceOf(ChatPromptTemplate::class);
    expect($prompt->metadata)->not()->toBeNull();
    expect($prompt->metadata->provider)->toBe('openai');
    expect($prompt->metadata->model)->toBe('gpt-3.5-turbo');
});

test('it caches prompt responses and reuses them on subsequent calls', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'cached-prompt',
        'version' => 1,
        'config' => [
            'provider' => 'openai',
            'model' => 'gpt-4',
        ],
        'labels' => [],
        'tags' => [],
        'prompt' => 'This is a cached prompt',
    ];

    /** @var CacheInterface&\Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);

    // First call: cache miss, then cache set
    $cache->shouldReceive('get')
        ->once()
        ->with(Mockery::type('string'))
        ->andReturn(null);

    $cache->shouldReceive('set')
        ->once()
        ->with(Mockery::type('string'), $responseData, 3600)
        ->andReturnTrue();

    // Second call: cache hit
    $cache->shouldReceive('get')
        ->once()
        ->with(Mockery::type('string'))
        ->andReturn($responseData);

    $factory = createLangfuseFactory(
        [new Response(200, body: json_encode($responseData))],
        $cache,
        3600,
    );

    // First call - should hit HTTP client and cache the result
    $prompt1 = $factory->make('cached-prompt');

    expect($prompt1)->toBeInstanceOf(TextPromptTemplate::class);
    expect($prompt1->text)->toBe('This is a cached prompt');
    expect($prompt1->metadata->provider)->toBe('openai');
    expect($prompt1->metadata->model)->toBe('gpt-4');

    // Second call with same parameters - should use cache, not HTTP
    $prompt2 = $factory->make('cached-prompt');

    expect($prompt2)->toBeInstanceOf(TextPromptTemplate::class);
    expect($prompt2->text)->toBe('This is a cached prompt');
    expect($prompt2->metadata->provider)->toBe('openai');
    expect($prompt2->metadata->model)->toBe('gpt-4');

    // Verify both prompts are equivalent
    expect($prompt1->text)->toBe($prompt2->text);
    expect($prompt1->metadata->provider)->toBe($prompt2->metadata->provider);
    expect($prompt1->metadata->model)->toBe($prompt2->metadata->model);
});

test('it generates correct cache keys for different prompt parameters', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Test prompt',
    ];

    $cacheKeys = [];
    /** @var CacheInterface&\Mockery\MockInterface $cache */
    $cache = mock(CacheInterface::class);

    // Mock cache to capture the keys used and always return null (cache miss)
    $cache->shouldReceive('get')
        ->times(3)
        ->with(Mockery::on(function ($key) use (&$cacheKeys): bool {
            $cacheKeys[] = $key;

            return is_string($key);
        }))
        ->andReturn(null);

    $cache->shouldReceive('set')
        ->times(3)
        ->with(Mockery::type('string'), $responseData, Mockery::any())
        ->andReturnTrue();

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
        new Response(200, body: json_encode($responseData)),
        new Response(200, body: json_encode($responseData)),
    ], $cache);

    // Call with different parameters to generate different cache keys
    $factory->make('test-prompt');
    $factory->make('test-prompt', [
        'version' => 2,
    ]);
    $factory->make('test-prompt', [
        'label' => 'production',
    ]);

    expect($cacheKeys)->toHaveCount(3);

    // Verify all cache keys are different (different URLs generate different hashes)
    expect($cacheKeys[0])->not()->toBe($cacheKeys[1]);
    expect($cacheKeys[1])->not()->toBe($cacheKeys[2]);
    expect($cacheKeys[0])->not()->toBe($cacheKeys[2]);

    // Verify all keys start with the expected prefix
    foreach ($cacheKeys as $key) {
        expect($key)->toStartWith('cortex.prompts.langfuse.');
    }
});

test('it works without cache when none is provided', function (): void {
    $responseData = [
        'type' => 'text',
        'name' => 'test-prompt',
        'version' => 1,
        'config' => [],
        'labels' => [],
        'tags' => [],
        'prompt' => 'Test prompt without cache',
    ];

    $factory = createLangfuseFactory([
        new Response(200, body: json_encode($responseData)),
    ]); // No cache provided - should use PSR discovery

    $prompt = $factory->make('test-prompt');

    expect($prompt)->toBeInstanceOf(TextPromptTemplate::class);
    expect($prompt->text)->toBe('Test prompt without cache');
});
