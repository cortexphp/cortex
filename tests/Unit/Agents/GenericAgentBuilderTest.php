<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Closure;
use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\ChatResult;
use Cortex\Contracts\ChatMemory;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use OpenAI\Responses\Chat\CreateStreamedResponse;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;

use function Cortex\Support\tool;
use function Cortex\Support\beforeModel;
use function Cortex\Support\beforePrompt;

test('it can build an agent with default values', function (): void {
    $builder = new GenericAgentBuilder();

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class)
        ->and($agent->getName())->toBe('generic_agent')
        ->and($agent->getPrompt())->toBeInstanceOf(ChatPromptTemplate::class);
});

test('it can build an agent with custom prompt', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $promptText = 'You are a helpful assistant.';
    $builder = new GenericAgentBuilder();
    $builder->withPrompt($promptText);

    expect($builder->prompt())->toBe($promptText);

    $agent = $builder->withLLM($llm)->build();

    expect($agent)->toBeInstanceOf(Agent::class)
        ->and($agent->getPrompt())->toBeInstanceOf(ChatPromptTemplate::class)
        ->and($agent->getMemory()->getMessages()->first()->text())->toContain('helpful assistant');
});

test('it can build an agent with ChatPromptBuilder', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $promptBuilder = Cortex::prompt([
        new UserMessage('You are a helpful assistant.'),
    ]);

    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withPrompt($promptBuilder)
        ->withLLM($llm)
        ->build();

    expect($agent)->toBeInstanceOf(Agent::class)
        ->and($agent->getPrompt())->toBeInstanceOf(ChatPromptTemplate::class);
});

test('it can build an agent with LLM', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->build();

    expect($agent->getLLM())->toBe($llm);
});

test('it can build an agent with LLM string', function (): void {
    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withPrompt('Say hello')
        ->withLLM('openai/gpt-4o')
        ->build();

    expect($agent->getLLM())->toBeInstanceOf(LLM::class);
});

test('it can build an agent with tools', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        fn(int $x, int $y): int => $x * $y,
    );

    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withPrompt('Say hello')
        ->withTools([$multiplyTool])
        ->build();

    expect($agent->getTools())->toHaveCount(1);
});

test('it can build an agent with tool choice', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        fn(int $x, int $y): int => $x * $y,
    );

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello')
        ->withTools([$multiplyTool])
        ->withToolChoice(ToolChoice::Required);

    expect($builder->toolChoice())->toBe(ToolChoice::Required);

    $agent = $builder->build();

    expect($agent->getLLM())->toBeInstanceOf(LLM::class)
        ->and($agent->getTools())->toHaveCount(1);
});

test('it can build an agent with output schema', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"name":"John","age":30}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $outputSchema = [
        Schema::string('name')->required(),
        Schema::integer('age')->required(),
    ];

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->withOutput($outputSchema);

    expect($builder->output())->toBe($outputSchema);

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class);

    // Verify output schema is applied by invoking and checking parsed output
    $result = $agent->invoke();
    expect($result->content())->toHaveKeys(['name', 'age'])
        ->and($result->content()['name'])->toBe('John')
        ->and($result->content()['age'])->toBe(30);
});

test('it can build an agent with output mode', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->withOutputMode(StructuredOutputMode::Json);

    expect($builder->outputMode())->toBe(StructuredOutputMode::Json);

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class);
});

test('it can build an agent with memory store', function (): void {
    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withPrompt('Say hello')
        ->withMemoryStore(new InMemoryStore())
        ->build();

    expect($agent->getMemory())->toBeInstanceOf(ChatMemory::class);
});

test('it can build an agent with max steps', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        fn(int $x, int $y): int => $x * $y,
    );

    $llm = OpenAIChat::fake([
        // First response: tool call
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_123',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'multiply',
                                    'arguments' => '{"x":3,"y":4}',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]),
        // Second response: final answer
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'The result is 12',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Calculate 3 * 4')
        ->withLLM($llm)
        ->withTools([$multiplyTool])
        ->withMaxSteps(10);

    expect($builder->maxSteps())->toBe(10);

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class);

    // Verify maxSteps is respected by checking steps don't exceed limit
    $result = $agent->invoke();
    expect($agent->getSteps())->toHaveCount(2) // Initial step + step after tool call
        ->and($agent->getSteps()->count())->toBeLessThanOrEqual(10);
});

test('it can build an agent with strict mode', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello to {name}')
        ->withLLM($llm)
        ->withStrict(false);

    expect($builder->strict())->toBeFalse();

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class);

    // Verify strict mode is applied - non-strict should allow missing variables
    $result = $agent->invoke(input: []); // Missing 'name' variable
    expect($result)->toBeInstanceOf(ChatResult::class);
});

test('it can build an agent with initial prompt variables', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello John',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $variables = [
        'name' => 'John',
    ];

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello to {name}')
        ->withLLM($llm)
        ->withInitialPromptVariables($variables);

    expect($builder->initialPromptVariables())->toBe($variables);

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class);

    // Verify initial prompt variables are used by checking prompt formatting with memory
    $formattedMessages = $agent->getPrompt()->format([
        'messages' => $agent->getMemory()->getMessages(),
    ]);
    expect($formattedMessages->first()->text())->toContain('John');
});

test('it can build an agent with middleware', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $executionOrder = [];

    $beforePromptMiddleware = beforePrompt(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforePrompt';

        return $next($payload, $config);
    });

    $beforeModelMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforeModel';

        return $next($payload, $config);
    });

    $middleware = [$beforePromptMiddleware, $beforeModelMiddleware];

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->withMiddleware($middleware);

    expect($builder->middleware())->toBe($middleware)
        ->and($builder->middleware())->toHaveCount(2);

    $agent = $builder->build();

    $agent->invoke();

    expect($executionOrder)->toContain('beforePrompt')
        ->and($executionOrder)->toContain('beforeModel');
});

test('it can chain fluent methods', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        fn(int $x, int $y): int => $x * $y,
    );

    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withPrompt('You are a helpful assistant.')
        ->withLLM($llm)
        ->withTools([$multiplyTool])
        ->withToolChoice(ToolChoice::Auto)
        ->withMaxSteps(10)
        ->withStrict(true)
        ->withInitialPromptVariables([
            'name' => 'John',
        ])
        ->build();

    expect($agent)->toBeInstanceOf(Agent::class)
        ->and($agent->getTools())->toHaveCount(1)
        ->and($agent->getLLM())->toBe($llm);
});

test('it can invoke the built agent', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $builder = new GenericAgentBuilder();
    $result = $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);
});

test('it can stream from the built agent', function (): void {
    $llm = OpenAIChat::fake([
        CreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $builder = new GenericAgentBuilder();
    $result = $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->stream();

    expect($result)->toBeInstanceOf(ChatStreamResult::class);
});

test('it can use withName to change the agent name', function (): void {
    $builder = new GenericAgentBuilder();
    $agent = $builder
        ->withName('custom_agent')
        ->withPrompt('Say hello')
        ->build();

    expect($agent->getName())->toBe('custom_agent');
});

test('it can use withTools with tool choice', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        fn(int $x, int $y): int => $x * $y,
    );

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello')
        ->withTools([$multiplyTool], ToolChoice::Required);

    expect($builder->tools())->toHaveCount(1)
        ->and($builder->toolChoice())->toBe(ToolChoice::Required);

    $agent = $builder->build();

    expect($agent->getTools())->toHaveCount(1)
        ->and($agent->getTools()[0]->name())->toBe('multiply');
});

test('it can use withOutput with output mode', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"name":"John"}',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $outputSchema = [Schema::string('name')->required()];

    $builder = new GenericAgentBuilder();
    $builder
        ->withPrompt('Say hello')
        ->withLLM($llm)
        ->withOutput($outputSchema, StructuredOutputMode::Json);

    expect($builder->output())->toBe($outputSchema)
        ->and($builder->outputMode())->toBe(StructuredOutputMode::Json);

    $agent = $builder->build();

    expect($agent)->toBeInstanceOf(Agent::class);

    // Verify output schema and mode are applied
    $result = $agent->invoke();
    expect($result->content())->toHaveKey('name')
        ->and($result->content()['name'])->toBe('John');
});

test('it returns default values when methods are not called', function (): void {
    $builder = new GenericAgentBuilder();

    expect($builder->llm())->toBeNull()
        ->and($builder->tools())->toBe([])
        ->and($builder->toolChoice())->toBe(ToolChoice::Auto)
        ->and($builder->output())->toBeNull()
        ->and($builder->outputMode())->toBe(StructuredOutputMode::Auto)
        ->and($builder->memoryStore())->toBeNull()
        ->and($builder->maxSteps())->toBe(5)
        ->and($builder->strict())->toBeTrue()
        ->and($builder->initialPromptVariables())->toBe([])
        ->and($builder->middleware())->toBe([]);
});

test('it can use static make method', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $agent = GenericAgentBuilder::make([
        'prompt' => 'Say hello',
        'llm' => $llm,
    ]);

    expect($agent)->toBeInstanceOf(Agent::class);
});
