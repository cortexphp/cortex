<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Factories;

use Cortex\Facades\McpServer;
use Cortex\Prompts\Factories\McpPromptFactory;
use Cortex\Prompts\Templates\ChatPromptTemplate;

test('it can create a chat prompt template from a SSE MCP server', function (): void {
    $factory = new McpPromptFactory(
        McpServer::driver('local_http'),
    );

    // $prompt = $factory->make('simple_prompt');
    $prompt = $factory->make('complex_prompt');

    dd($prompt);

    expect($prompt)->toBeInstanceOf(ChatPromptTemplate::class);
    // expect($prompt->messages)->toHaveCount(3);
    // expect($prompt->messages[0])->toBeInstanceOf(SystemMessage::class);
    // expect($prompt->messages[0]->content)->toBe('You are a helpful assistant.');
    // expect($prompt->messages[1])->toBeInstanceOf(UserMessage::class);
    // expect($prompt->messages[1]->content)->toBe('What is the capital of {{country}}?');
    // expect($prompt->messages[2])->toBeInstanceOf(MessagePlaceholder::class);
    // expect($prompt->messages[2]->name)->toBe('history');
})->todo('Look at how to mock MCP server');
