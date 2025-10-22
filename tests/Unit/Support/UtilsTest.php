<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Support;

use Cortex\Support\Utils;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;

test('can convert string to llm', function (string $input, string $instance, ModelProvider $provider, string $model): void {
    $llm = Utils::toLLM($input);

    expect($llm)->toBeInstanceOf($instance)
        ->and($llm->getModelProvider())->toBe($provider)
        ->and($llm->getModel())->toBe($model)
        ->and($llm->getModelInfo()->name)->toBe($model);
})->with([
    'openai:gpt-5' => [
        'input' => 'openai:gpt-5',
        'instance' => OpenAIChat::class,
        'provider' => ModelProvider::OpenAI,
        'model' => 'gpt-5',
    ],
    'ollama:llama3.2-vision:latest' => [
        'input' => 'ollama:llama3.2-vision:latest',
        'instance' => OpenAIChat::class,
        'provider' => ModelProvider::Ollama,
        'model' => 'llama3.2-vision:latest',
    ],
    'xai:grok-2-1212' => [
        'input' => 'xai:grok-2-1212',
        'instance' => OpenAIChat::class,
        'provider' => ModelProvider::XAI,
        'model' => 'grok-2-1212',
    ],
    'gemini:gemini-2.5-pro-preview-tts' => [
        'input' => 'gemini:gemini-2.5-pro-preview-tts',
        'instance' => OpenAIChat::class,
        'provider' => ModelProvider::Gemini,
        'model' => 'gemini-2.5-pro-preview-tts',
    ],
    'anthropic:claude-3-7-sonnet-20250219' => [
        'input' => 'anthropic:claude-3-7-sonnet-20250219',
        'instance' => AnthropicChat::class,
        'provider' => ModelProvider::Anthropic,
        'model' => 'claude-3-7-sonnet-20250219',
    ],
]);

test('can convert string to llm with custom separator', function (): void {
    $llm = Utils::toLLM('openai/gpt-5', '/');

    expect($llm)->toBeInstanceOf(OpenAIChat::class)
        ->and($llm->getModelProvider())->toBe(ModelProvider::OpenAI)
        ->and($llm->getModel())->toBe('gpt-5')
        ->and($llm->getModelInfo()->name)->toBe('gpt-5');
});
