<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Prompts\Templates;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ChatResult;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Support\Collection;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\OutputParsers\JsonOutputParser;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\JsonSchema\Exceptions\SchemaException;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;

test('it can format a chat prompt template', function (): void {
    $prompt = new ChatPromptTemplate([
        new UserMessage('Hello, my name is {name}!'),
    ]);

    $messages = $prompt->format([
        'name' => 'John',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(1);
    expect($messages[0]->text())->toBe('Hello, my name is John!');
});

test('it can format a chat prompt template with multiple variables and messages', function (): void {
    $prompt = new ChatPromptTemplate([
        new SystemMessage('You are an expert in the field of {field}.'),
        new UserMessage('Solve the following problem: {problem}. Speak in {language}.'),
    ]);

    $messages = $prompt->format([
        'field' => 'mathematics',
        'problem' => '4 + 5',
        'language' => 'French',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(2);
    expect($messages[0]->content())->toBe('You are an expert in the field of mathematics.');
    expect($messages[1]->content())->toBe('Solve the following problem: 4 + 5. Speak in French.');
});

test('it can format a chat prompt template with a variable that is not present when strict is false', function (): void {
    $prompt = new ChatPromptTemplate([
        new UserMessage('Hello, my name is {name}! I am {age} years old.'),
    ], strict: false);

    $messages = $prompt->format([
        'name' => 'John',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(1);
    expect($messages[0]->content())->toBe('Hello, my name is John! I am {age} years old.');
});

test('it can format a chat prompt template with a single variable that is a string', function (): void {
    $prompt = new ChatPromptTemplate([
        new UserMessage('Hello, my name is {name}!'),
    ]);

    $messages = $prompt->handlePipeable('John', new RuntimeConfig(), function ($formatted) {
        return $formatted;
    });

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(1);
    expect($messages[0]->content())->toBe('Hello, my name is John!');
});

test('it can get the variables from a chat prompt template with different messsage content', function (): void {
    $prompt = new ChatPromptTemplate([
        new SystemMessage('You are an expert in the field of {field}.'),
        new UserMessage([
            new TextContent(
                <<<PROMPT
                    Solve the following problem: {problem}.
                    Speak in {language}.
                    Use the image as a reference.
                    PROMPT,
            ),
            new ImageContent('{image_url}'),
        ]),
    ]);

    $variables = $prompt->variables();

    expect($variables->toArray())->toBe(['field', 'problem', 'language', 'image_url']);

    $inputSchema = $prompt->defaultInputSchema();
    expect($inputSchema)->toBeInstanceOf(ObjectSchema::class);
    expect($inputSchema->getPropertyKeys())->toBe(['field', 'problem', 'language', 'image_url']);

    $messages = $prompt->format([
        'field' => 'mathematics',
        'problem' => '4 + 5',
        'language' => 'French',
        'image_url' => 'https://example.com/image.png',
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages[0]->content())->toBe('You are an expert in the field of mathematics.');
    expect($messages[1]->content()[0]->text)->toBe(
        "Solve the following problem: 4 + 5.\n" .
        "Speak in French.\n" .
        'Use the image as a reference.',
    );
    expect($messages[1]->content()[1]->url)->toBe('https://example.com/image.png');
});

test('it can format a chat prompt template with a placeholder', function (): void {
    $prompt = new ChatPromptTemplate([
        new SystemMessage('You are an expert in the field of {field}.'),
        new MessagePlaceholder('history'),
    ]);

    $variables = $prompt->variables();

    expect($variables)->toBeInstanceOf(Collection::class)->toHaveCount(2);
    expect($variables->toArray())->toBe(['field', 'history']);

    $messages = $prompt->format([
        'field' => 'mathematics',
        'problem' => '4 + 5',
        'history' => [
            new UserMessage('Solve the following problem: {problem}'),
            new AssistantMessage('The answer is 9.'),
        ],
    ]);

    expect($messages)->toBeInstanceOf(MessageCollection::class);
    expect($messages)->toHaveCount(3);
    expect($messages[0]->content())->toBe('You are an expert in the field of mathematics.');
    expect($messages[1]->content())->toBe('Solve the following problem: 4 + 5');
    expect($messages[2]->content())->toBe('The answer is 9.');
});

test('it throws an exception when a variable is the wrong type when strict is true', function (): void {
    $schema = Schema::object()->properties(Schema::string('name')->required());
    $prompt = new ChatPromptTemplate([
        new UserMessage('Hello, my name is {name}!'),
    ], inputSchema: $schema, strict: true);

    $prompt->format([
        'name' => 123,
    ]);
})->throws(SchemaException::class);

test('it can call an llm with metadata', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => "Hello John! It's nice to meet you.",
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $prompt = new ChatPromptTemplate([
        new UserMessage('Hello, my name is {name}!'),
    ], metadata: new PromptMetadata(
        parameters: [
            'temperature' => 0.5,
            'max_tokens' => 100,
        ],
    ));

    /** @var \Cortex\LLM\Data\ChatResult $result */
    $result = $prompt->llm($llm)->invoke([
        'name' => 'John',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class);
    expect($result->generation->message->text())->toBe("Hello John! It's nice to meet you.");

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['temperature'] === 0.5 && $parameters['max_completion_tokens'] === 100;
    });
});

test('it can call an llm with an output parser', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"setup":"Why did the dog sit in the shade?","punchline":"Because he didn\'t want to be a hot dog!"}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $prompt = new ChatPromptTemplate([
        new UserMessage('Tell me a joke about {topic}'),
    ]);

    /** @var array<string, mixed> $result */
    $result = $prompt->llm($llm)->output(new JsonOutputParser())->invoke([
        'topic' => 'dogs',
    ]);

    expect($result)->toBeArray()
        ->and($result['setup'])->toBe('Why did the dog sit in the shade?')
        ->and($result['punchline'])->toBe("Because he didn't want to be a hot dog!");

    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        return $parameters['model'] === 'gpt-4o'
            && $parameters['messages'][0]['content'] === 'Tell me a joke about dogs';
    });
});

test('it can call an llm with a separate provider and model string', function (): void {
    $prompt = new ChatPromptTemplate([
        new UserMessage('Tell me a joke about {topic}'),
    ]);

    $pipeline = $prompt->llm('anthropic', 'claude-4-5-sonnet-20260219');

    $stages = $pipeline->getStages();

    expect($stages)->toHaveCount(2);
    expect($stages[0])->toBeInstanceOf(ChatPromptTemplate::class);
    expect($stages[1])->toBeInstanceOf(AnthropicChat::class);

    /** @var \Cortex\LLM\Contracts\LLM $llm */
    $llm = $stages[1];

    expect($llm->getModel())->toBe('claude-4-5-sonnet-20260219');
});

test('it can call an llm with a shortcut string', function (): void {
    $prompt = new ChatPromptTemplate([
        new UserMessage('Tell me a joke about {topic}'),
    ]);

    $pipeline = $prompt->llm('anthropic/claude-4-5-sonnet-20260219');

    $stages = $pipeline->getStages();

    expect($stages)->toHaveCount(2);
    expect($stages[0])->toBeInstanceOf(ChatPromptTemplate::class);
    expect($stages[1])->toBeInstanceOf(AnthropicChat::class);

    /** @var \Cortex\LLM\Contracts\LLM $llm */
    $llm = $stages[1];

    expect($llm->getModel())->toBe('claude-4-5-sonnet-20260219');
});

test('it can call an llm with from metadata', function (): void {
    $prompt = new ChatPromptTemplate([
        new UserMessage('Tell me a joke about {topic}'),
    ]);

    $prompt->withMetadata(new PromptMetadata(
        provider: 'anthropic',
        model: 'claude-4-5-sonnet-20260219',
        parameters: [
            'temperature' => 0.5,
            'max_tokens' => 100,
        ],
        structuredOutput: Schema::object()
            ->properties(
                Schema::string('setup')->required(),
                Schema::string('punchline')->required(),
            ),
        structuredOutputMode: StructuredOutputMode::Auto,
    ));

    $pipeline = $prompt->llm();

    $stages = $pipeline->getStages();

    expect($stages)->toHaveCount(2);
    expect($stages[0])->toBeInstanceOf(ChatPromptTemplate::class);
    expect($stages[1])->toBeInstanceOf(AnthropicChat::class);

    /** @var \Cortex\LLM\Contracts\LLM $llm */
    $llm = $stages[1];

    expect($llm->getModel())->toBe('claude-4-5-sonnet-20260219');
    expect($llm->getParameters())->toBe([
        'temperature' => 0.5,
        'max_tokens' => 100,
    ]);

    $structuredOutputConfig = $llm->getStructuredOutputConfig();

    expect($structuredOutputConfig)->toBeInstanceOf(StructuredOutputConfig::class);
    expect($structuredOutputConfig->schema)->toBeInstanceOf(ObjectSchema::class);
    expect($structuredOutputConfig->schema->getPropertyKeys())->toBe(['setup', 'punchline']);
});
