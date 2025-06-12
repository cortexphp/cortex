<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Tasks;

use Cortex\Cortex;
use DateTimeImmutable;
use Cortex\Facades\LLM;
use Cortex\LLM\Data\Usage;
use Cortex\Attributes\Tool;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\TavilySearch;
use Cortex\Tasks\Enums\TaskType;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGeneration;
use Illuminate\Support\Facades\Http;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\JsonSchema\Types\StringSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\LLM\Data\Messages\AssistantMessage;

use function Cortex\Support\task;
use function Cortex\Support\tool;

test('it can run a basic task', function (): void {
    $task = Cortex::task('holiday_generator', TaskType::Structured)
        ->llm(
            'ollama',
            fn(LLMContract $llm): LLMContract => $llm->withModel('mistral-small')
                ->withMaxTokens(1000)
                ->withTemperature(0.5),
        )
        // ->llm('lmstudio')
        // ->raw()
        ->user('Invent a new holiday and describe its traditions. Max 2 paragraphs.')
        ->properties(
            new StringSchema('name'),
            new StringSchema('description'),
        )
        ->build();

    // dump($task->invoke());
    foreach ($task->stream() as $chunk) {
        dump($chunk);
    }

    dump($task->memory()->getMessages()->toArray());
    dd($task->usage()->toArray());
})->skip();

test('it can run with a schema output', function (): void {
    LLM::fake([
        new ChatGeneration(
            message: new AssistantMessage('{"Sentiment": "positive"}'),
            index: 0,
            createdAt: new DateTimeImmutable(),
            finishReason: FinishReason::Stop,
        ),
        new ChatGeneration(
            message: new AssistantMessage('{"Sentiment": "negative"}'),
            index: 1,
            createdAt: new DateTimeImmutable(),
            finishReason: FinishReason::Stop,
        ),
        new ChatGeneration(
            message: new AssistantMessage('{"Sentiment": "neutral"}'),
            index: 2,
            createdAt: new DateTimeImmutable(),
            finishReason: FinishReason::Stop,
        ),
    ]);

    enum Sentiment: string
    {
        case Positive = 'positive';
        case Negative = 'negative';
        case Neutral = 'neutral';
    }

    $analyseSentiment = task('sentiment_analysis', TaskType::Structured)
        ->user('Analyze the sentiment of this text: {input}')
        ->output(Sentiment::class);

    expect($analyseSentiment([
        'input' => 'This pizza is awesome',
    ]))->toBe(Sentiment::Positive);
    expect($analyseSentiment([
        'input' => 'This pizza is terrible',
    ]))->toBe(Sentiment::Negative);
    expect($analyseSentiment([
        'input' => 'This pizza is okay',
    ]))->toBe(Sentiment::Neutral);
});

test('it can build a task using a class output', function (): void {
    enum Sex: string
    {
        case Male = 'male';
        case Female = 'female';
    }

    $user = new class () {
        public string $name;

        public string $email;

        public int $age;

        public Sex $sex;
    };

    $generateUser = Cortex::task('data_generator', TaskType::Structured)
        ->llm('ollama', 'mistral-small')
        ->system('You are a data generator.')
        ->user('Generate a user with the following details: {details}')
        ->output($user::class)
        ->build();

    $user = $generateUser([
        'details' => 'young man',
    ]);

    dump($user);
    dump($generateUser->memory()->getMessages());
    dd($generateUser->usage());

    expect($user)->toBeInstanceOf($user::class);
    expect($user->name)->toBeString();
    expect($user->email)->toBeString();
    expect($user->age)->toBeInt();
    expect($user->sex)->toBeInstanceOf(Sex::class);
})->skip();

test('it can build and run a task that uses a tool', function (): void {
    LLM::fake([
        ChatGeneration::fromMessage(
            message: new AssistantMessage(toolCalls: new ToolCallCollection([
                new ToolCall(
                    id: '1',
                    function: new FunctionCall(
                        name: 'get_weather',
                        arguments: [
                            'location' => 'Manchester',
                        ],
                    ),
                ),
            ])),
            finishReason: FinishReason::ToolCalls,
        ),
        ChatGeneration::fromMessage(
            message: new AssistantMessage('The weather in Manchester is sunny and 23 degrees Celsius.'),
            finishReason: FinishReason::Stop,
        ),
    ]);

    $weatherTool = tool(
        'get_weather',
        'Get the current weather for a given location',
        fn(string $location): string => sprintf('The weather in %s is sunny and 23 degrees Celsius.', $location),
    );

    $getWeather = Cortex::task('weather_forecast')
        ->system('You are a weather forecaster. Use the tool to get the weather for a given location.')
        ->user('What is the weather in {location}?')
        ->tools([$weatherTool])
        ->build();

    $result = $getWeather([
        'location' => 'Manchester',
    ]);

    expect($result)->toBe('The weather in Manchester is sunny and 23 degrees Celsius.');
    expect($getWeather->memory()->getMessages())->toHaveCount(5);
    expect($getWeather->usage())->toBeInstanceOf(Usage::class);

    // TODO: Streaming still broken
    // foreach ($getWeather->stream([
    //     'location' => 'Manchester',
    // ]) as $chunk) {
    //     dump($chunk);
    // }

    // dump($getWeather->memory()->getMessages()->toArray());
    // dd($getWeather->usage());
});

test('it can run a task with multiple tool calls', function (): void {
    $multiply = #[Tool(name: 'multiply', description: 'Use when you need to multiply two numbers')] fn(int $x, int $y): int => $x * $y;
    $add = #[Tool(name: 'add', description: 'Use when you need to add two numbers')] fn(int $x, int $y): int => $x + $y;

    LLM::fake([
        ChatGeneration::fromMessage(
            message: new AssistantMessage(toolCalls: new ToolCallCollection([
                new ToolCall(
                    id: '1',
                    function: new FunctionCall(
                        name: 'multiply',
                        arguments: [
                            'x' => 3,
                            'y' => 12,
                        ],
                    ),
                ),
                new ToolCall(
                    id: '2',
                    function: new FunctionCall(
                        name: 'multiply',
                        arguments: [
                            'x' => 11,
                            'y' => 49,
                        ],
                    ),
                ),
            ])),
            finishReason: FinishReason::ToolCalls,
        ),
        ChatGeneration::fromMessage(
            message: new AssistantMessage(toolCalls: new ToolCallCollection([
                new ToolCall(
                    id: '3',
                    function: new FunctionCall(
                        name: 'add',
                        arguments: [
                            'x' => 36,
                            'y' => 539,
                        ],
                    ),
                ),
            ])),
            finishReason: FinishReason::ToolCalls,
        ),
        ChatGeneration::fromMessage(
            message: new AssistantMessage('The result is 575.'),
            finishReason: FinishReason::Stop,
        ),
    ]);

    $mathTask = Cortex::task('math')
        ->llm('openai', 'gpt-4o-mini')
        ->system('You are a math expert. Use the tools to solve the problem.')
        ->user('{input}')
        ->tools([$multiply, $add])
        ->maxIterations(5)
        ->build();

    $result = $mathTask->invoke([
        'input' => 'Take the results of 3 * 12 and 11 * 49 and add them together.',
    ]);

    expect($result)->toBe('The result is 575.');
    expect($mathTask->memory()->getMessages())->toHaveCount(8);
    expect($mathTask->usage())->toBeInstanceOf(Usage::class);

    // dump($result);

    // TODO: Streaming still broken
    // foreach ($mathTask->stream([
    //     'input' => 'Take the results of 3 * 12 and 11 * 49 and add them together.',
    // ]) as $chunk) {
    //     dump($chunk);
    // }

    // $result = $mathTask->invoke([
    //     'input' => 'Take the results of 3 * 12 and 11 * 49 and add them together.',
    // ]);

    // dump($result);

    // dump($mathTask->memory()->getMessages()->toArray());
    // dd($mathTask->usage());
});

test('reAct with tools', function (): void {
    $tavily = new TavilySearch(env('TAVILY_API_KEY', ''));
    $multiply = #[Tool(name: 'multiply', description: 'Use when you need to multiply two numbers')] fn(int $x, int $y): int => $x * $y;
    $subtract = #[Tool(name: 'subtract', description: 'Use when you need to subtract two numbers')] fn(int $x, int $y): int => $x - $y;

    Http::preventStrayRequests();

    Http::fake([
        'https://api.tavily.com/search' => Http::sequence()
            ->push([
                'answer' => "Olivia Wilde's boyfriend in 2025 is Dane DiLiegro, as they sparked dating rumors after attending a Lakers game together on January 23, 2025.",
            ])
            ->push([
                'answer' => 'Dane DiLiegro is 35 years old.',
            ]),
    ]);

    LLM::fake([
        ChatGeneration::fromMessage(
            message: new AssistantMessage(toolCalls: new ToolCallCollection([
                new ToolCall(
                    id: '1',
                    function: new FunctionCall(
                        name: $tavily->name(),
                        arguments: [
                            'query' => 'Olivia Wilde boyfriend 2025',
                        ],
                    ),
                ),
            ])),
            finishReason: FinishReason::ToolCalls,
        ),
        ChatGeneration::fromMessage(
            message: new AssistantMessage(toolCalls: new ToolCallCollection([
                new ToolCall(
                    id: '2',
                    function: new FunctionCall(
                        name: $tavily->name(),
                        arguments: [
                            'query' => 'Dane DiLiegro age',
                        ],
                    ),
                ),
            ])),
            finishReason: FinishReason::ToolCalls,
        ),
        ChatGeneration::fromMessage(
            message: new AssistantMessage(toolCalls: new ToolCallCollection([
                new ToolCall(
                    id: '3',
                    function: new FunctionCall(
                        name: 'multiply',
                        arguments: [
                            'x' => 35,
                            'y' => 2,
                        ],
                    ),
                ),
            ])),
            finishReason: FinishReason::ToolCalls,
        ),
        ChatGeneration::fromMessage(
            message: new AssistantMessage("Dane DiLiegro's age multiplied by 2 is 70."),
            finishReason: FinishReason::Stop,
        ),
    ]);

    $reAct = task('reAct')
        ->llm('openai', 'gpt-4o-mini')
        // ->llm('ollama', 'mistral-small')
        // ->llm('xai')
        ->messages([
            new SystemMessage('You are a helpful assistant that can use tools to answer questions. Think step by step. Current date: ' . now()->format('Y-m-d')),
            new UserMessage('{input}'),
        ])
        ->tools([$tavily, $multiply, $subtract])
        ->maxIterations(5)
        // ->raw()
        ->build();

    $result = $reAct->invoke([
        // 'input' => 'What is the age gap between the current US President and his wife?',
        'input' => "I need to find out who Olivia Wilde's boyfriend is and then multiply his age by 2",
    ]);

    // dump($result);

    // $result = $reAct->stream([
    //     'input' => 'I need to find out who Olivia Wilde\'s boyfriend is and then multiply his age by 2',
    //     // 'input' => 'How old is the UK Prime Ministers wife?',
    // ]);

    // $result->each(function ($chunk) {
    //     dump($chunk);
    //     // dump($chunk->id . ' - ' . $chunk->contentSoFar);
    // });

    // foreach ($result as $chunk) {
    //     if ($chunk instanceof ChatStreamResult) {
    //         foreach ($chunk as $chunk) {
    //             dump($chunk);
    //         }
    //     } else {
    //         dump($chunk);
    //     }
    // }

    expect($result)->toBe("Dane DiLiegro's age multiplied by 2 is 70.");

    // dump($reAct->memory()->getMessages()->toArray());
    // dd($reAct->usage());
});
