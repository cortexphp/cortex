<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Support;

use Cortex\Support\Utils;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;

test('can convert string to llm', function (string $input, string $instance, ModelProvider $provider, string $model): void {
    expect(Utils::isLLMShortcut($input))->toBeTrue();

    $llm = Utils::llm($input)->ignoreFeatures();

    expect($llm)->toBeInstanceOf($instance)
        ->and($llm->getModelProvider())->toBe($provider)
        ->and($llm->getModel())->toBe($model)
        ->and($llm->getModelInfo()?->name)->toBe($model);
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
