<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit;

use Cortex\Cortex;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;

describe('LLM', function () {
    test('it can get an LLM instance via different parameters', function (): void {
        expect(Cortex::llm('openai', 'gpt-4o'))->toBeInstanceOf(OpenAIChat::class);
        expect(Cortex::llm('openai/gpt-4o'))->toBeInstanceOf(OpenAIChat::class);
    });
});
