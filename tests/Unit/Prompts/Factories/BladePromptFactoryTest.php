<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Factories;

use Cortex\LLM\Data\ChatResult;
use Cortex\Prompts\BladePromptContext;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Tools\Prebuilt\OpenMeteoWeatherTool;
use Cortex\Prompts\Factories\BladePromptFactory;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;

uses(InteractsWithViews::class);

afterEach(function (): void {
    BladePromptContext::clear();
});

test('it can create a blade prompt template', function (): void {
    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-prompt');

    expect($template)->toBeInstanceOf(ChatPromptTemplate::class);
});

test('it can format a blade prompt with variables', function (): void {
    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-prompt');

    $messages = $template->format([
        'topic' => 'programming',
    ]);

    $variables = $template->variables();

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(2);
    expect($messages[0]->role()->value)->toBe('system');
    expect($messages[0]->text())->toBe('You are a professional comedian.');
    expect($messages[1]->role()->value)->toBe('user');
    expect($messages[1]->text())->toBe('Tell me a joke about programming.');

    expect($template->metadata)->not->toBeNull();
    expect($template->metadata->provider)->toBe('lmstudio');
    expect($template->metadata->model)->toBe('gpt-oss:20b');
    expect($template->metadata->parameters)->toHaveKey('temperature', 1.5);
    expect($template->metadata->parameters)->toHaveKey('max_tokens', 500);

    expect($template->metadata)->not->toBeNull();
    expect($template->metadata->structuredOutput)->not->toBeNull();

    expect($variables)->toContain('topic');
});

test('it can format a blade prompt with multiple messages', function (): void {
    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-example');

    $messages = $template->format([
        'name' => 'Alice',
        'language' => 'Python',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(2);
    expect($messages[0]->role()->value)->toBe('system');
    expect($messages[0]->text())->toBe('You are a helpful coding assistant who writes clean, well-documented code.');
    expect($messages[1]->role()->value)->toBe('user');
    expect($messages[1]->text())->toBe('Write a hello world program in Python for a person named Alice.');
});

test('it can use blade prompt with llm', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"setup":"Why do programmers prefer dark mode?","punchline":"Because light attracts bugs!"}',
                        'refusal' => null,
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $llm->ignoreFeatures();

    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-prompt');

    $template->format([
        'topic' => 'programming',
    ]);

    /** @var \Cortex\LLM\Data\ChatResult $result */
    $result = $template->llm($llm)->invoke([
        'topic' => 'programming',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class);
    expect($result->generation->message->text())->toContain('programmers');

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    // Verify that metadata parameters were applied
    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['temperature'] === 1.5
            && $parameters['max_completion_tokens'] === 500;
    });
});

test('it falls back to single user message when no directives are used', function (): void {
    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-simple');

    $messages = $template->format([
        'query' => 'world',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(1);
    expect($messages[0]->role()->value)->toBe('user');
    expect($messages[0]->text())->toBe('Hello world!');
});

test('it handles blade conditionals correctly', function (): void {
    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-conditional');

    // Test formal
    $messages = $template->format([
        'name' => 'Alice',
        'formal' => true,
    ]);
    expect($messages[1]->text())->toContain('Good day, Alice.');

    // Test informal
    $messages = $template->format([
        'name' => 'Bob',
        'formal' => false,
    ]);
    expect($messages[1]->text())->toContain('Hey Bob!');
});

test('it captures tools configuration from blade prompt', function (): void {
    $factory = new BladePromptFactory(__DIR__ . '/../../../fixtures/prompts');
    $template = $factory->make('test-tools');

    $messages = $template->format([
        'query' => 'What is the weather in Manchester?',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(2);
    expect($messages[0]->role()->value)->toBe('system');
    expect($messages[0]->text())->toBe('You are a helpful assistant with access to tools.');
    expect($messages[1]->role()->value)->toBe('user');
    expect($messages[1]->text())->toBe('What is the weather in Manchester?');

    expect($template->metadata)->not->toBeNull();
    expect($template->metadata->tools)->toHaveCount(2);
    expect($template->metadata->tools)->toContain(OpenMeteoWeatherTool::class);
});
