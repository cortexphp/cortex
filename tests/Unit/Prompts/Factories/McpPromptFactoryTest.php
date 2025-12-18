<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Factories;

use Mockery;
use Exception;
use PhpMcp\Client\Client;
use Cortex\Exceptions\PromptException;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\Prompts\Contracts\PromptTemplate;
use PhpMcp\Client\Model\Content\TextContent;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\Prompts\Factories\McpPromptFactory;
use PhpMcp\Client\Model\Content\PromptMessage;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use PhpMcp\Client\JsonRpc\Results\GetPromptResult;
use PhpMcp\Client\Model\Definitions\PromptDefinition;
use PhpMcp\Client\Model\Definitions\PromptArgumentDefinition;
use Cortex\LLM\Data\Messages\Content\TextContent as CortexTextContent;

test('it can create a chat prompt template without arguments', function (): void {
    $promptDefinition = new PromptDefinition(
        name: 'simple_prompt',
        description: 'A simple test prompt',
        arguments: [],
    );

    $compiledPrompt = new GetPromptResult(
        messages: [
            new PromptMessage(
                role: 'user',
                content: new TextContent('How much wood would a woodchuck chuck if a woodchuck could chuck wood?'),
            ),
        ],
        description: 'Test prompt result',
    );

    $mockClient = Mockery::mock(Client::class);

    $mockClient->shouldReceive('initialize')->once();
    $mockClient->shouldReceive('listPrompts')->once()->andReturn([$promptDefinition]);
    $mockClient->shouldReceive('getPrompt')->with('simple_prompt')->once()->andReturn($compiledPrompt);
    $mockClient->shouldReceive('disconnect')->once();

    $factory = new McpPromptFactory($mockClient);

    $prompt = $factory->make('simple_prompt');

    expect($prompt)->toBeInstanceOf(ChatPromptTemplate::class);
    expect($prompt->messages)->toHaveCount(1);
    expect($prompt->messages[0])->toBeInstanceOf(UserMessage::class);
    expect($prompt->messages[0]->content[0])->toBeInstanceOf(CortexTextContent::class);
    expect($prompt->messages[0]->content[0]->text)->toBe('How much wood would a woodchuck chuck if a woodchuck could chuck wood?');
});

test('it can create a chat prompt template with template arguments', function (): void {
    $promptDefinition = new PromptDefinition(
        name: 'complex_prompt',
        description: 'A template prompt with arguments',
        arguments: [
            new PromptArgumentDefinition(
                name: 'country',
                description: 'The country to ask about',
                required: true,
            ),
        ],
    );

    $getPromptResult = new GetPromptResult(
        messages: [
            new PromptMessage(
                role: 'user',
                content: new TextContent('What is the capital of {country}?'),
            ),
            new PromptMessage(
                role: 'assistant',
                content: new TextContent('Paris'),
            ),
            new PromptMessage(
                role: 'user',
                content: new TextContent('What is the population of that city?'),
            ),
        ],
        description: 'Complex template prompt result',
    );

    $mockClient = Mockery::mock(Client::class);

    $mockClient->shouldReceive('initialize')->once();
    $mockClient->shouldReceive('listPrompts')->once()->andReturn([$promptDefinition]);
    $mockClient->shouldReceive('getPrompt')
        ->with('complex_prompt', [
            'country' => '{country}',
        ])
        ->once()
        ->andReturn($getPromptResult);
    $mockClient->shouldReceive('disconnect')->once();

    $factory = new McpPromptFactory($mockClient);

    $prompt = $factory->make('complex_prompt');

    expect($prompt)->toBeInstanceOf(ChatPromptTemplate::class);
    expect($prompt->messages)->toHaveCount(3);
    expect($prompt->messages[0])->toBeInstanceOf(UserMessage::class);
    expect($prompt->messages[0]->content[0]->text)->toBe('What is the capital of {country}?');
    expect($prompt->messages[1])->toBeInstanceOf(AssistantMessage::class);
    expect($prompt->messages[1]->content[0]->text)->toBe('Paris');
    expect($prompt->messages[2])->toBeInstanceOf(UserMessage::class);
    expect($prompt->messages[2]->content[0]->text)->toBe('What is the population of that city?');

    expect($prompt->inputSchema)->not()->toBeNull();
    expect($prompt->inputSchema->toArray())->toBe([
        'type' => 'object',
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'title' => 'complex_prompt',
        'description' => 'A template prompt with arguments',
        'properties' => [
            'country' => [
                'type' => 'string',
                'description' => 'The country to ask about',
            ],
        ],
        'required' => ['country'],
    ]);
});

test('it throws exception when prompt is not found', function (): void {
    $mockClient = Mockery::mock(Client::class);

    $mockClient->shouldReceive('initialize')->once();
    $mockClient->shouldReceive('listPrompts')->once()->andReturn([]);
    $mockClient->shouldReceive('disconnect')->once();

    $factory = new McpPromptFactory($mockClient);

    expect(fn(): PromptTemplate => $factory->make('non_existent_prompt'))
        ->toThrow(PromptException::class, 'Prompt not found: non_existent_prompt');
});

test('it throws exception when MCP client fails', function (): void {
    $mockClient = Mockery::mock(Client::class);

    $mockClient->shouldReceive('initialize')->once();
    $mockClient->shouldReceive('listPrompts')->once()->andThrow(new Exception('MCP server connection failed'));
    $mockClient->shouldReceive('disconnect')->once();

    $factory = new McpPromptFactory($mockClient);

    expect(fn(): PromptTemplate => $factory->make('any_prompt'))
        ->toThrow(PromptException::class, 'Failed to list prompts: MCP server connection failed');
});
