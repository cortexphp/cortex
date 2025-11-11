<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit;

use Closure;
use Exception;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\Attributes\Tool;
use Cortex\Tools\ClosureTool;
use Cortex\Contracts\Pipeable;
use Cortex\Events\PipelineEnd;
use OpenAI\Testing\ClientFake;
use Cortex\LLM\Data\ChatResult;
use Cortex\Events\PipelineError;
use Cortex\Events\PipelineStart;
use Cortex\LLM\Drivers\FakeChat;
use League\Event\EventDispatcher;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\Pipeline\RuntimeContext;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\Exceptions\PipelineException;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\OutputParsers\JsonOutputParser;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\OutputParsers\StringOutputParser;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\OutputParsers\JsonOutputToolsParser;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use OpenAI\Responses\Chat\CreateStreamedResponse;

use function Cortex\Support\prompt;

test('pipeline processes callable stages', function (): void {
    $pipeline = new Pipeline();

    $pipeline->pipe(function (array $payload, RuntimeContext $context, $next) {
        $payload['first'] = true;

        return $next($payload, $context);
    });

    $pipeline->pipe(function (array $payload, RuntimeContext $context, $next) {
        $payload['second'] = true;

        return $next($payload, $context);
    });

    $result = $pipeline->invoke([
        'initial' => true,
    ]);

    expect($result)->toBe([
        'initial' => true,
        'first' => true,
        'second' => true,
    ]);
});

test('pipeline processes pipeable implementation', function (): void {
    $pipeline = new Pipeline();

    // Create a test stage implementing Pipeable
    $stage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
        {
            $payload['stage_interface'] = true;

            return $next($payload, $context);
        }
    };

    $pipeline->pipe($stage);

    $result = $pipeline->invoke([
        'initial' => true,
    ]);

    expect($result)->toBe([
        'initial' => true,
        'stage_interface' => true,
    ]);
});

test('pipeline maintains stage order', function (): void {
    $pipeline = new Pipeline();
    $order = [];

    $pipeline->pipe(function ($payload, RuntimeContext $context, $next) use (&$order) {
        $order[] = 1;
        $result = $next($payload, $context);
        $order[] = 4;

        return $result;
    });

    $pipeline->pipe(function ($payload, RuntimeContext $context, $next) use (&$order) {
        $order[] = 2;
        $result = $next($payload, $context);
        $order[] = 3;

        return $result;
    });

    $pipeline->invoke([]);

    expect($order)->toBe([1, 2, 3, 4]);
});

test('pipeline can modify payload at any stage', function (): void {
    $pipeline = new Pipeline();

    $pipeline->pipe(function (array $payload, RuntimeContext $context, $next) {
        $payload['value'] *= 2;
        $result = $next($payload, $context);
        ++$result['value'];

        return $result;
    });

    $pipeline->pipe(function (array $payload, RuntimeContext $context, $next) {
        $payload['value'] += 3;
        $result = $next($payload, $context);
        $result['value'] *= 2;

        return $result;
    });

    $result = $pipeline->invoke([
        'value' => 2,
    ]);

    // Initial value: 2
    // First stage: 2 * 2 = 4
    // Second stage: 4 + 3 = 7
    // Second stage return: 7 * 2 = 14
    // First stage return: 14 + 1 = 15
    expect($result)->toBe([
        'value' => 15,
    ]);
});

test('pipeline handles empty pipeline', function (): void {
    $pipeline = new Pipeline();
    $payload = [
        'test' => true,
    ];

    $result = $pipeline->invoke($payload);

    expect($result)->toBe($payload);
});

test('pipeline accepts stages in constructor', function (): void {
    // Create stages of different types
    $callableStage = function (array $payload, RuntimeContext $context, $next) {
        $payload['callable'] = true;

        return $next($payload, $context);
    };

    $interfaceStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
        {
            $payload['interface'] = true;

            return $next($payload, $context);
        }
    };

    // Create pipeline with stages in constructor
    $pipeline = new Pipeline(
        $callableStage,
        $interfaceStage,
    );

    $result = $pipeline->invoke([
        'initial' => true,
    ]);

    expect($result)->toBe([
        'initial' => true,
        'callable' => true,
        'interface' => true,
    ]);
});

test('pipeline can be used as a stage in another pipeline', function (): void {
    // Create a pipeline that appends text
    $appendPipeline = new Pipeline();
    $appendPipeline->pipe(function (string $payload, RuntimeContext $context, $next) {
        return $next($payload . ' appended', $context);
    });

    // Create a pipeline that prepends text
    $prependPipeline = new Pipeline();
    $prependPipeline->pipe(function (string $payload, RuntimeContext $context, $next) {
        return $next('prepended ' . $payload, $context);
    });

    // Create a pipeline that uses both pipelines as stages
    $pipeline = new Pipeline();
    $pipeline
        ->pipe($appendPipeline)
        ->pipe($prependPipeline);

    $result = $pipeline->invoke('original');

    expect($result)->toBe('prepended original appended');
});

test('pipeline supports multiple levels of nesting', function (): void {
    // Level 3 (innermost)
    $level3 = new Pipeline();
    $level3->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' level3', $context));

    // Level 2
    $level2 = new Pipeline();
    $level2->pipe($level3)->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' level2', $context));

    // Level 1 (outermost)
    $level1 = new Pipeline();
    $level1->pipe($level2)->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' level1', $context));

    $result = $level1->invoke('start');

    expect($result)->toBe('start level3 level2 level1');
});

test('pipeline supports nesting with Pipeable implementations', function (): void {
    // Create stages that implement Pipeable
    $appendStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
        {
            return $next($payload . ' appended', $context);
        }
    };

    $prependStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
        {
            return $next('prepended ' . $payload, $context);
        }
    };

    $upperStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeContext $context, Closure $next): mixed
        {
            return strtoupper((string) $next($payload, $context));
        }
    };

    // Create nested pipelines using the stages
    $innerPipeline = new Pipeline();
    $innerPipeline->pipe($appendStage);

    $middlePipeline = new Pipeline();
    $middlePipeline
        ->pipe($innerPipeline)
        ->pipe($prependStage);

    $outerPipeline = new Pipeline();
    $outerPipeline
        ->pipe($middlePipeline)
        ->pipe($upperStage);

    $result = $outerPipeline->invoke('hello');

    expect($result)->toBe('PREPENDED HELLO APPENDED');
});

test('pipeline supports when() and unless() from Conditionable trait', function (): void {
    $pipeline = new Pipeline();
    $result = '';

    // Test when() with true condition
    $pipeline->when(true, function (Pipeline $pipeline) use (&$result): Pipeline {
        $result .= 'when_true';

        return $pipeline;
    });

    // Test when() with false condition
    $pipeline->when(false, function (Pipeline $pipeline) use (&$result): Pipeline {
        $result .= '_should_not_execute';

        return $pipeline;
    });

    // Test unless() with false condition
    $pipeline->unless(false, function (Pipeline $pipeline) use (&$result): Pipeline {
        $result .= '_unless_false';

        return $pipeline;
    });

    // Test unless() with true condition
    $pipeline->unless(true, function (Pipeline $pipeline) use (&$result): Pipeline {
        $result .= '_should_not_execute';

        return $pipeline;
    });

    expect($result)->toBe('when_true_unless_false');
});

test('pipeline conditional methods can modify pipeline', function (): void {
    $pipeline = new Pipeline();

    $pipeline
        ->when(true, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' first', $context)))
        ->when(false, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' skipped', $context)))
        ->unless(false, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' second', $context)))
        ->unless(true, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeContext $context, $next) => $next($payload . ' also_skipped', $context)));

    $result = $pipeline->invoke('start');

    expect($result)->toBe('start first second');
});

test('it can run a pipeline via chat with event listeners', function (): void {
    $prompt = new ChatPromptTemplate([new UserMessage('Tell me a joke about {topic}')]);
    $model = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage("Why did the dog sit in the shade? Because it didn't want to be a hot dog!"),
        ),
    ]);
    $outputParser = new StringOutputParser();

    $pipeline = new Pipeline(
        $prompt,
        $model,
        $outputParser,
    );

    $eventDispatcher = new EventDispatcher();
    $startCalled = false;
    $endCalled = false;

    $eventDispatcher->subscribeTo(PipelineStart::class, function (PipelineStart $event) use ($pipeline, &$startCalled): void {
        $startCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->payload)->toBe([
            'topic' => 'dogs',
        ]);
    });

    $eventDispatcher->subscribeTo(PipelineEnd::class, function (PipelineEnd $event) use ($pipeline, &$endCalled): void {
        $endCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->payload)->toBe([
            'topic' => 'dogs',
        ]);
        expect($event->result)->toBe("Why did the dog sit in the shade? Because it didn't want to be a hot dog!");
    });

    $pipeline->setEventDispatcher($eventDispatcher);

    $result = $pipeline->invoke([
        'topic' => 'dogs',
    ]);

    expect($result)->toBe("Why did the dog sit in the shade? Because it didn't want to be a hot dog!");
    expect($startCalled)->toBeTrue();
    expect($endCalled)->toBeTrue();
});

test('it can run a pipeline via chat with an error event', function (): void {
    $pipeline = new Pipeline(function (mixed $payload, RuntimeContext $context, Closure $next): void {
        throw new Exception('Test error');
    });

    $eventDispatcher = new EventDispatcher();
    $startCalled = false;
    $errorCalled = false;

    $eventDispatcher->subscribeTo(PipelineStart::class, function (PipelineStart $event) use ($pipeline, &$startCalled): void {
        $startCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->payload)->toBe('foo');
    });

    $eventDispatcher->subscribeTo(PipelineError::class, function (PipelineError $event) use ($pipeline, &$errorCalled): void {
        $errorCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->payload)->toBe('foo');
        expect($event->exception)->toBeInstanceOf(Exception::class);
        expect($event->exception->getMessage())->toBe('Test error');
    });

    $pipeline->setEventDispatcher($eventDispatcher);

    try {
        $pipeline->invoke('foo');
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Test error');
    }

    expect($startCalled)->toBeTrue();
    expect($errorCalled)->toBeTrue();
});

test('it can run a pipeline via chat without an output parser', function (): void {
    $prompt = new ChatPromptTemplate([new UserMessage('Tell me a joke about {topic}')]);
    $model = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage("Why did the dog sit in the shade? Because it didn't want to be a hot dog!"),
        ),
    ]);

    $pipeline = new Pipeline($prompt, $model);

    $result = $pipeline->invoke([
        'topic' => 'dogs',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class);
    expect($result->generation->message->text())->toBe("Why did the dog sit in the shade? Because it didn't want to be a hot dog!");
});

test('it can run a pipeline with a prompt that returns json', function (): void {
    $prompt = new ChatPromptTemplate([new UserMessage('Tell me a joke about {topic} in JSON format')]);
    $model = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage('```json
            {
                "setup": "Why did the dog sit in the shade?",
                "punchline": "Because it didn\'t want to be a hot dog!"
            }
            ```'),
        ),
    ]);
    $outputParser = new JsonOutputParser();

    $pipeline = new Pipeline(
        $prompt,
        $model,
        $outputParser,
    );

    $result = $pipeline->invoke([
        'topic' => 'dogs',
    ]);

    expect($result)->toBeArray();
    expect($result['setup'])->toBe('Why did the dog sit in the shade?');
    expect($result['punchline'])->toBe("Because it didn't want to be a hot dog!");
});

test('it can run a pipeline with a closure added', function (): void {
    $prompt = new ChatPromptTemplate([new UserMessage('Tell me a joke about {topic} in JSON format')]);
    $model = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage('```json
            {
                "setup": "Why did the dog sit in the shade?",
                "punchline": "Because it didn\'t want to be a hot dog!"
            }
            ```'),
        ),
    ]);
    $outputParser = new JsonOutputParser();

    $tellAJoke = $prompt->pipe($model)
        ->pipe($outputParser)
        ->pipe(fn(array $result, RuntimeContext $context, $next): string => $next(implode(' | ', $result), $context));

    $result = $tellAJoke([
        'topic' => 'dogs',
    ]);

    expect($result)->toBe("Why did the dog sit in the shade? | Because it didn't want to be a hot dog!");
});

test('it throws an exception if the prompt template input is given and not an array', function (): void {
    $pipeline = new Pipeline(
        new ChatPromptTemplate([new UserMessage('Tell me a joke about dogs')]),
    );

    expect(fn(): mixed => $pipeline('hello'))->toThrow(
        PipelineException::class,
        'A prompt template must be passed null or an array of variables.',
    );

    expect(fn(): mixed => $pipeline())->not->toThrow(
        PipelineException::class,
    );
});

test('it can stream a pipeline with a json output parser via chat', function (): void {
    $client = new ClientFake([
        CreateStreamedResponse::fake(fopen(__DIR__ . '/../fixtures/openai/chat-stream-json.txt', 'r')),
    ]);

    $prompt = new ChatPromptTemplate([
        new UserMessage('Tell me a joke about {topic} in JSON format'),
    ]);
    $model = new OpenAIChat($client, 'gpt-3.5-turbo', ModelProvider::OpenAI);
    $model->withStreaming();

    $outputParser = new JsonOutputParser();

    $pipeline = $prompt->pipe($model)->pipe($outputParser);

    /** @var \Cortex\LLM\Data\ChatStreamResult $chunks */
    $chunks = $pipeline->invoke([
        'topic' => 'dogs',
    ]);

    $final = $chunks->reduce(function (array $carry, array $chunk): array {
        return $chunk;
    }, []);

    expect($final)->toBeArray();
    expect($final['setup'])->toBe('Why did the dog sit in the shade?');
    expect($final['punchline'])->toBe("Because it didn't want to be a hot dog!");
});

test('it can stream a pipeline with a string output parser', function (): void {
    $client = new ClientFake([
        CreateStreamedResponse::fake(fopen(__DIR__ . '/../fixtures/openai/chat-stream-json.txt', 'r')),
    ]);

    $prompt = new ChatPromptTemplate([
        new UserMessage('Tell me a joke about {topic}'),
    ]);
    $model = new OpenAIChat($client, 'gpt-3.5-turbo', ModelProvider::OpenAI);
    $model->withStreaming();

    $outputParser = new StringOutputParser();

    $pipeline = $prompt->pipe($model)->pipe($outputParser);

    /** @var \Cortex\LLM\Data\ChatStreamResult $chunks */
    $chunks = $pipeline->invoke([
        'topic' => 'dogs',
    ]);

    $final = $chunks->reduce(function (string $carry, string $chunk): string {
        expect($chunk)->toBeString();

        return $carry . $chunk;
    }, '');

    expect($final)->toBe('{"setup":"Why did the dog sit in the shade?","punchline":"Because it didn\'t want to be a hot dog!"}');
});

test('it can run tools', function (): void {
    $multiply = #[Tool(name: 'multiply', description: 'Multiplies two numbers')] fn(int $x, int $y): int => $x * $y;
    $add = #[Tool(name: 'add', description: 'Adds two numbers')] fn(int $x, int $y): int => $x + $y;

    $llmWithTools = LLM::provider('openai')->withTools([$multiply, $add]);

    $pipeline = prompt('What is 3 * 12? Also, what is 11 + 49?')
        ->pipe($llmWithTools);

    $message = $pipeline->invoke();

    expect($message)->toBeInstanceOf(AssistantMessage::class);

    expect($message->toolCalls)->toBeInstanceOf(ToolCallCollection::class);
    expect($message->toolCalls[0]->function->name)->toBe('multiply');

    $arguments = $message->toolCalls[0]->function->arguments;
    expect($arguments)->toBeArray();
    expect($arguments['x'])->toBe(3);
    expect($arguments['y'])->toBe(12);

    expect($message->toolCalls[1]->function->name)->toBe('add');

    $arguments = $message->toolCalls[1]->function->arguments;
    expect($arguments)->toBeArray();
    expect($arguments['x'])->toBe(11);
    expect($arguments['y'])->toBe(49);
})->todo();

test('it can run tools with streamed output', function (): void {
    $multiply = #[Tool(name: 'multiply', description: 'Multiplies two numbers')] fn(int $x, int $y): int => $x * $y;
    $add = #[Tool(name: 'add', description: 'Adds two numbers')] fn(int $x, int $y): int => $x + $y;

    $llmWithTools = LLM::provider('openai')
        ->withTools([$multiply, $add])
        ->withStreaming();

    $pipeline = prompt('What is 3 * 12? Also, what is 11 + 49?')
        ->pipe($llmWithTools);

    /** @var \Cortex\LLM\Data\ChatStreamResult $chunks */
    $chunks = $pipeline->invoke();

    foreach ($chunks as $chunk) {
        dump($chunk->message->toolCalls);
    }

    // TODO: Assert that the tool calls are correct
})->todo();

test('it can parse tool calls and execute them', function (): void {
    $multiply = #[Tool(name: 'multiply', description: 'Multiplies two numbers')] fn(int $x, int $y): int => $x * $y;

    $llmWithTools = LLM::provider('ollama')->withModel('llama3.2')->withTools([
        $multiply,
    ]);

    $pipeline = prompt([
        new SystemMessage('Answer the users question using the tools available to you. If you cannot answer the question, say so.'),
        new UserMessage('{input}'),
    ])
        ->pipe($llmWithTools) // Determine which tools to use
        ->pipe(new JsonOutputToolsParser(key: 'multiply', singleToolCall: true)) // Parse the arguments of the tool call
        ->pipe(new ClosureTool($multiply)); // Execute the tool call

    $result = $pipeline->invoke([
        'input' => 'What is 3 * 12?',
    ]);

    expect($result)->toBe(36);
})->todo();

test('processes parallel group stages', function (): void {
    $pipeline = new Pipeline();
    $executionOrder = [];

    $pipeline->pipe([
        function (array $payload, RuntimeContext $context, Closure $next) use (&$executionOrder) {
            $executionOrder[] = [
                'stage' => 'a',
                'time' => microtime(true),
            ];
            usleep(1000); // Tiny 1ms delay to ensure measurable time difference
            $payload['a'] = 1;

            return $next($payload, $context);
        },
        function (array $payload, RuntimeContext $context, Closure $next) use (&$executionOrder) {
            $executionOrder[] = [
                'stage' => 'b',
                'time' => microtime(true),
            ];
            usleep(1000); // Tiny 1ms delay to ensure measurable time difference
            $payload['b'] = 2;

            return $next($payload, $context);
        },
    ])->pipe(function (array $results, RuntimeContext $context, Closure $next) use (&$executionOrder) {
        $executionOrder[] = [
            'stage' => 'merge',
            'time' => microtime(true),
        ];

        return $next(array_merge(...array_values($results)), $context);
    });

    $result = $pipeline->invoke([]);

    // Get time differences between stages
    $timeDiffs = [];
    $counter = count($executionOrder);
    for ($i = 1; $i < $counter; $i++) {
        $timeDiffs[] = $executionOrder[$i]['time'] - $executionOrder[$i - 1]['time'];
    }

    // If running in parallel:
    // 1. First two stages should start very close to each other (small time diff)
    // 2. Merge stage should happen after both parallel stages
    expect($timeDiffs[0])->toBeLessThan(0.005) // Less than 5ms between parallel stages
        ->and($executionOrder[0]['stage'])->toBeIn(['a', 'b'])
        ->and($executionOrder[1]['stage'])->toBeIn(['a', 'b'])
        ->and($executionOrder[2]['stage'])->toBe('merge')
        ->and($result)->toBe([
            'a' => 1,
            'b' => 2,
        ]);
});

test('pipeline context can be referenced, adjusted, and passed through stages', function (): void {
    $pipeline = new Pipeline();

    // Stage 1: Read from context and set a value
    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        // Reference context - read initial value
        $initialValue = $context->get('counter', 0);
        expect($initialValue)->toBe(0);

        // Adjust context - set a new value
        $context->set('counter', $initialValue + 1);
        $context->set('stage1_executed', true);

        // Pass context through to next stage
        return $next($payload, $context);
    });

    // Stage 2: Read modified context, adjust it further, and pass through
    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        // Reference context - read value set by previous stage
        $counter = $context->get('counter');
        expect($counter)->toBe(1);
        expect($context->get('stage1_executed'))->toBeTrue();

        // Adjust context - increment counter and add new value
        $context->set('counter', $counter + 1);
        $context->set('stage2_executed', true);

        // Pass context through to next stage
        return $next($payload, $context);
    });

    // Stage 3: Read final context values
    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        // Reference context - verify values from previous stages
        expect($context->get('counter'))->toBe(2);
        expect($context->get('stage1_executed'))->toBeTrue();
        expect($context->get('stage2_executed'))->toBeTrue();

        // Adjust context - add final value
        $context->set('stage3_executed', true);
        $context->set('final_counter', $context->get('counter'));

        // Pass context through
        return $next($payload, $context);
    });

    // Create initial context with some settings
    $initialContext = new RuntimeContext([
        'initial_setting' => 'test',
    ]);

    $result = $pipeline->invoke([
        'data' => 'test',
    ], $initialContext);

    // Verify result
    expect($result)->toBe([
        'data' => 'test',
    ]);

    // Verify context was modified through all stages
    expect($initialContext->get('counter'))->toBe(2);
    expect($initialContext->get('stage1_executed'))->toBeTrue();
    expect($initialContext->get('stage2_executed'))->toBeTrue();
    expect($initialContext->get('stage3_executed'))->toBeTrue();
    expect($initialContext->get('final_counter'))->toBe(2);
    expect($initialContext->get('initial_setting'))->toBe('test'); // Original value preserved
});

test('pipeline context modifications persist across stages', function (): void {
    $pipeline = new Pipeline();

    // Stage 1: Modify context
    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        $context->set('visited_stages', [1]);
        $context->set('total_modifications', 1);

        return $next($payload, $context);
    });

    // Stage 2: Read and modify context
    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        $visited = $context->get('visited_stages', []);
        $visited[] = 2;
        $context->set('visited_stages', $visited);
        $context->set('total_modifications', $context->get('total_modifications', 0) + 1);

        return $next($payload, $context);
    });

    // Stage 3: Read and modify context
    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        $visited = $context->get('visited_stages', []);
        $visited[] = 3;
        $context->set('visited_stages', $visited);
        $context->set('total_modifications', $context->get('total_modifications', 0) + 1);

        return $next($payload, $context);
    });

    $context = new RuntimeContext();
    $result = $pipeline->invoke([
        'data' => 'test',
    ], $context);

    // Verify all modifications persisted
    expect($context->get('visited_stages'))->toBe([1, 2, 3]);
    expect($context->get('total_modifications'))->toBe(3);
});

test('pipeline context can use merge to add multiple settings at once', function (): void {
    $pipeline = new Pipeline();

    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        // Merge multiple settings at once
        $context->merge([
            'setting1' => 'value1',
            'setting2' => 'value2',
            'setting3' => 'value3',
        ]);

        return $next($payload, $context);
    });

    $pipeline->pipe(function (mixed $payload, RuntimeContext $context, Closure $next) {
        // Verify merged settings are available
        expect($context->get('setting1'))->toBe('value1');
        expect($context->get('setting2'))->toBe('value2');
        expect($context->get('setting3'))->toBe('value3');

        // Merge additional settings (should not overwrite existing)
        $context->merge([
            'setting4' => 'value4',
        ]);

        return $next($payload, $context);
    });

    $context = new RuntimeContext([
        'existing' => 'preserved',
    ]);
    $result = $pipeline->invoke([
        'data' => 'test',
    ], $context);

    // Verify all settings are present
    expect($context->get('existing'))->toBe('preserved');
    expect($context->get('setting1'))->toBe('value1');
    expect($context->get('setting2'))->toBe('value2');
    expect($context->get('setting3'))->toBe('value3');
    expect($context->get('setting4'))->toBe('value4');
    expect($context->has('setting1'))->toBeTrue();
    expect($context->has('nonexistent'))->toBeFalse();
});
