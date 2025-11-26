<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit;

use Closure;
use Exception;
use Throwable;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\Attributes\Tool;
use Cortex\Events\StageEnd;
use Cortex\Pipeline\Context;
use Cortex\Events\StageError;
use Cortex\Events\StageStart;
use Cortex\Tools\ClosureTool;
use Cortex\Contracts\Pipeable;
use Cortex\Events\PipelineEnd;
use OpenAI\Testing\ClientFake;
use Cortex\LLM\Data\ChatResult;
use Cortex\Events\PipelineError;
use Cortex\Events\PipelineStart;
use Cortex\LLM\Drivers\FakeChat;
use League\Event\EventDispatcher;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatGeneration;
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

    $pipeline->pipe(function (array $payload, RuntimeConfig $config, $next) {
        $payload['first'] = true;

        return $next($payload, $config);
    });

    $pipeline->pipe(function (array $payload, RuntimeConfig $config, $next) {
        $payload['second'] = true;

        return $next($payload, $config);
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

        public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            $payload['stage_interface'] = true;

            return $next($payload, $config);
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

    $pipeline->pipe(function ($payload, RuntimeConfig $config, $next) use (&$order) {
        $order[] = 1;
        $result = $next($payload, $config);
        $order[] = 4;

        return $result;
    });

    $pipeline->pipe(function ($payload, RuntimeConfig $config, $next) use (&$order) {
        $order[] = 2;
        $result = $next($payload, $config);
        $order[] = 3;

        return $result;
    });

    $pipeline->invoke([]);

    expect($order)->toBe([1, 2, 3, 4]);
});

test('pipeline can modify payload at any stage', function (): void {
    $pipeline = new Pipeline();

    $pipeline->pipe(function (array $payload, RuntimeConfig $config, $next) {
        $payload['value'] *= 2;
        $result = $next($payload, $config);
        ++$result['value'];

        return $result;
    });

    $pipeline->pipe(function (array $payload, RuntimeConfig $config, $next) {
        $payload['value'] += 3;
        $result = $next($payload, $config);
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
    $callableStage = function (array $payload, RuntimeConfig $config, $next) {
        $payload['callable'] = true;

        return $next($payload, $config);
    };

    $interfaceStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            $payload['interface'] = true;

            return $next($payload, $config);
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
    $appendPipeline->pipe(function (string $payload, RuntimeConfig $config, $next) {
        return $next($payload . ' appended', $config);
    });

    // Create a pipeline that prepends text
    $prependPipeline = new Pipeline();
    $prependPipeline->pipe(function (string $payload, RuntimeConfig $config, $next) {
        return $next('prepended ' . $payload, $config);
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
    $level3->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' level3', $config));

    // Level 2
    $level2 = new Pipeline();
    $level2->pipe($level3)->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' level2', $config));

    // Level 1 (outermost)
    $level1 = new Pipeline();
    $level1->pipe($level2)->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' level1', $config));

    $result = $level1->invoke('start');

    expect($result)->toBe('start level3 level2 level1');
});

test('pipeline supports nesting with Pipeable implementations', function (): void {
    // Create stages that implement Pipeable
    $appendStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            return $next($payload . ' appended', $config);
        }
    };

    $prependStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            return $next('prepended ' . $payload, $config);
        }
    };

    $upperStage = new class () implements Pipeable {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            return strtoupper((string) $next($payload, $config));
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
        ->when(true, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' first', $config)))
        ->when(false, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' skipped', $config)))
        ->unless(false, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' second', $config)))
        ->unless(true, fn(Pipeline $pipeline): Pipeline => $pipeline->pipe(fn($payload, RuntimeConfig $config, $next) => $next($payload . ' also_skipped', $config)));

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
    $pipeline = new Pipeline(function (mixed $payload, RuntimeConfig $config, Closure $next): void {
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

test('pipeline instance-specific listeners work correctly', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => $next($payload . ' processed', $config),
    );

    $startCalled = false;
    $endCalled = false;

    $pipeline->onStart(function (PipelineStart $event) use ($pipeline, &$startCalled): void {
        $startCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->payload)->toBe('test');
    });

    $pipeline->onEnd(function (PipelineEnd $event) use ($pipeline, &$endCalled): void {
        $endCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->result)->toBe('test processed');
    });

    $result = $pipeline->invoke('test');

    expect($result)->toBe('test processed');
    expect($startCalled)->toBeTrue();
    expect($endCalled)->toBeTrue();
});

test('pipeline instance-specific error listeners work correctly', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => throw new Exception('Test error'),
    );

    $errorCalled = false;

    $pipeline->onError(function (PipelineError $event) use ($pipeline, &$errorCalled): void {
        $errorCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->exception)->toBeInstanceOf(Exception::class);
        expect($event->exception->getMessage())->toBe('Test error');
    });

    try {
        $pipeline->invoke('test');
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Test error');
    }

    expect($errorCalled)->toBeTrue();
});

test('pipeline instance-specific stage listeners work correctly', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => $next($payload . ' stage1', $config),
        fn($payload, RuntimeConfig $config, $next) => $next($payload . ' stage2', $config),
    );

    $stageStartCalls = [];
    $stageEndCalls = [];

    $pipeline->onStageStart(function (StageStart $event) use ($pipeline, &$stageStartCalls): void {
        expect($event->pipeline)->toBe($pipeline);
        $stageStartCalls[] = $event->stage;
    });

    $pipeline->onStageEnd(function (StageEnd $event) use ($pipeline, &$stageEndCalls): void {
        expect($event->pipeline)->toBe($pipeline);
        $stageEndCalls[] = $event->stage;
    });

    $result = $pipeline->invoke('test');

    expect($result)->toBe('test stage1 stage2');
    expect($stageStartCalls)->toHaveCount(2);
    expect($stageEndCalls)->toHaveCount(2);
});

test('pipeline instance-specific stage error listeners work correctly', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => throw new Exception('Stage error'),
    );

    $stageErrorCalled = false;

    $pipeline->onStageError(function (StageError $event) use ($pipeline, &$stageErrorCalled): void {
        $stageErrorCalled = true;
        expect($event->pipeline)->toBe($pipeline);
        expect($event->exception)->toBeInstanceOf(Exception::class);
        expect($event->exception->getMessage())->toBe('Stage error');
    });

    try {
        $pipeline->invoke('test');
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Stage error');
    }

    expect($stageErrorCalled)->toBeTrue();
});

test('pipeline catch method receives exception and RuntimeConfig', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => throw new Exception('Test error'),
    );

    $catchCalled = false;
    $receivedException = null;
    $receivedConfig = null;

    $pipeline->catch(function (Throwable $exception, RuntimeConfig $config) use (&$catchCalled, &$receivedException, &$receivedConfig): void {
        $catchCalled = true;
        $receivedException = $exception;
        $receivedConfig = $config;
    });

    $config = new RuntimeConfig();

    try {
        $pipeline->invoke('test', $config);
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Test error');
    }

    expect($catchCalled)->toBeTrue();
    expect($receivedException)->not->toBeNull();

    if ($receivedException !== null) {
        expect($receivedException)->toBeInstanceOf(Exception::class);
        expect($receivedException->getMessage())->toBe('Test error');
    }

    expect($receivedConfig)->toBe($config);
});

test('pipeline catch method works for stage-level exceptions', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => $next($payload, $config),
        fn($payload, RuntimeConfig $config, $next) => throw new Exception('Stage error'),
    );

    $catchCalled = false;
    $receivedException = null;
    $receivedConfig = null;

    $pipeline->catch(function (Throwable $exception, RuntimeConfig $config) use (&$catchCalled, &$receivedException, &$receivedConfig): void {
        $catchCalled = true;
        $receivedException = $exception;
        $receivedConfig = $config;
    });

    $config = new RuntimeConfig();

    try {
        $pipeline->invoke('test', $config);
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Stage error');
    }

    expect($catchCalled)->toBeTrue();
    expect($receivedException)->not->toBeNull();

    if ($receivedException !== null) {
        expect($receivedException)->toBeInstanceOf(Exception::class);
        expect($receivedException->getMessage())->toBe('Stage error');
    }

    expect($receivedConfig)->toBe($config);
});

test('pipeline catch method can register multiple callbacks', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => throw new Exception('Test error'),
    );

    $catch1Called = false;
    $catch2Called = false;
    $catch3Called = false;

    $pipeline
        ->catch(function (Throwable $exception, RuntimeConfig $config) use (&$catch1Called): void {
            $catch1Called = true;
        })
        ->catch(function (Throwable $exception, RuntimeConfig $config) use (&$catch2Called): void {
            $catch2Called = true;
        })
        ->catch(function (Throwable $exception, RuntimeConfig $config) use (&$catch3Called): void {
            $catch3Called = true;
        });

    try {
        $pipeline->invoke('test');
    } catch (Exception $e) {
        expect($e->getMessage())->toBe('Test error');
    }

    // All catch callbacks should be called
    expect($catch1Called)->toBeTrue();
    expect($catch2Called)->toBeTrue();
    expect($catch3Called)->toBeTrue();
});

test('multiple pipeline instances have separate listeners', function (): void {
    $pipeline1 = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => $next($payload . ' p1', $config),
    );

    $pipeline2 = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => $next($payload . ' p2', $config),
    );

    $p1StartCalled = false;
    $p1EndCalled = false;
    $p2StartCalled = false;
    $p2EndCalled = false;

    $pipeline1->onStart(function (PipelineStart $event) use ($pipeline1, &$p1StartCalled): void {
        expect($event->pipeline)->toBe($pipeline1);
        $p1StartCalled = true;
    });

    $pipeline1->onEnd(function (PipelineEnd $event) use ($pipeline1, &$p1EndCalled): void {
        expect($event->pipeline)->toBe($pipeline1);
        $p1EndCalled = true;
    });

    $pipeline2->onStart(function (PipelineStart $event) use ($pipeline2, &$p2StartCalled): void {
        expect($event->pipeline)->toBe($pipeline2);
        $p2StartCalled = true;
    });

    $pipeline2->onEnd(function (PipelineEnd $event) use ($pipeline2, &$p2EndCalled): void {
        expect($event->pipeline)->toBe($pipeline2);
        $p2EndCalled = true;
    });

    $result1 = $pipeline1->invoke('test');
    $result2 = $pipeline2->invoke('test');

    expect($result1)->toBe('test p1');
    expect($result2)->toBe('test p2');
    expect($p1StartCalled)->toBeTrue();
    expect($p1EndCalled)->toBeTrue();
    expect($p2StartCalled)->toBeTrue();
    expect($p2EndCalled)->toBeTrue();
});

test('pipeline can chain multiple instance-specific listeners', function (): void {
    $pipeline = new Pipeline(
        fn($payload, RuntimeConfig $config, $next) => $next($payload . ' processed', $config),
    );

    $callOrder = [];

    $pipeline
        ->onStart(function (PipelineStart $event) use (&$callOrder): void {
            $callOrder[] = 'start1';
        })
        ->onStart(function (PipelineStart $event) use (&$callOrder): void {
            $callOrder[] = 'start2';
        })
        ->onEnd(function (PipelineEnd $event) use (&$callOrder): void {
            $callOrder[] = 'end1';
        })
        ->onEnd(function (PipelineEnd $event) use (&$callOrder): void {
            $callOrder[] = 'end2';
        });

    $pipeline->invoke('test');

    expect($callOrder)->toBe(['start1', 'start2', 'end1', 'end2']);
});

test('pipeline instance-specific listeners work with pipeable stages', function (): void {
    $prompt = new ChatPromptTemplate([new UserMessage('Hello {name}')]);
    $model = new FakeChat([
        ChatGeneration::fromMessage(
            new AssistantMessage('Hello World!'),
        ),
    ]);
    $outputParser = new StringOutputParser();

    $pipeline = new Pipeline($prompt, $model, $outputParser);

    $stageStartCalls = [];
    $stageEndCalls = [];

    $pipeline->onStageStart(function (StageStart $event) use ($pipeline, &$stageStartCalls): void {
        expect($event->pipeline)->toBe($pipeline);
        $stageStartCalls[] = $event->stage::class;
    });

    $pipeline->onStageEnd(function (StageEnd $event) use ($pipeline, &$stageEndCalls): void {
        expect($event->pipeline)->toBe($pipeline);
        $stageEndCalls[] = $event->stage::class;
    });

    $result = $pipeline->invoke([
        'name' => 'World',
    ]);

    expect($result)->toBe('Hello World!');
    expect($stageStartCalls)->toHaveCount(3); // prompt, model, parser
    expect($stageEndCalls)->toHaveCount(3);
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
        ->pipe(fn(array $result, RuntimeConfig $config, $next): string => $next(implode(' | ', $result), $config));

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
        function (array $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder) {
            $executionOrder[] = [
                'stage' => 'a',
                'time' => microtime(true),
            ];
            usleep(1000); // Tiny 1ms delay to ensure measurable time difference
            $payload['a'] = 1;

            return $next($payload, $config);
        },
        function (array $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder) {
            $executionOrder[] = [
                'stage' => 'b',
                'time' => microtime(true),
            ];
            usleep(1000); // Tiny 1ms delay to ensure measurable time difference
            $payload['b'] = 2;

            return $next($payload, $config);
        },
    ])->pipe(function (array $results, RuntimeConfig $config, Closure $next) use (&$executionOrder) {
        $executionOrder[] = [
            'stage' => 'merge',
            'time' => microtime(true),
        ];

        return $next(array_merge(...array_values($results)), $config);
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
    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        // Reference context - read initial value
        $initialValue = $config->context->get('counter', 0);
        expect($initialValue)->toBe(0);

        // Adjust context - set a new value
        $config->context->set('counter', $initialValue + 1);
        $config->context->set('stage1_executed', true);

        // Pass context through to next stage
        return $next($payload, $config);
    });

    // Stage 2: Read modified context, adjust it further, and pass through
    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        // Reference context - read value set by previous stage
        $counter = $config->context->get('counter');
        expect($counter)->toBe(1);
        expect($config->context->get('stage1_executed'))->toBeTrue();

        // Adjust context - increment counter and add new value
        $config->context->set('counter', $counter + 1);
        $config->context->set('stage2_executed', true);

        // Pass context through to next stage
        return $next($payload, $config);
    });

    // Stage 3: Read final context values
    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        // Reference context - verify values from previous stages
        expect($config->context->get('counter'))->toBe(2);
        expect($config->context->get('stage1_executed'))->toBeTrue();
        expect($config->context->get('stage2_executed'))->toBeTrue();

        // Adjust context - add final value
        $config->context->set('stage3_executed', true);
        $config->context->set('final_counter', $config->context->get('counter'));

        // Pass context through
        return $next($payload, $config);
    });

    // Create initial context with some settings
    $initialConfig = new RuntimeConfig(
        context: new Context([
            'initial_setting' => 'test',
        ]),
    );

    $result = $pipeline->invoke([
        'data' => 'test',
    ], $initialConfig);

    // Verify result
    expect($result)->toBe([
        'data' => 'test',
    ]);

    // Verify context was modified through all stages
    expect($initialConfig->context->get('counter'))->toBe(2);
    expect($initialConfig->context->get('stage1_executed'))->toBeTrue();
    expect($initialConfig->context->get('stage2_executed'))->toBeTrue();
    expect($initialConfig->context->get('stage3_executed'))->toBeTrue();
    expect($initialConfig->context->get('final_counter'))->toBe(2);
    expect($initialConfig->context->get('initial_setting'))->toBe('test'); // Original value preserved
});

test('pipeline context modifications persist across stages', function (): void {
    $pipeline = new Pipeline();

    // Stage 1: Modify context
    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        $config->context->set('visited_stages', [1]);
        $config->context->set('total_modifications', 1);

        return $next($payload, $config);
    });

    // Stage 2: Read and modify context
    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        $visited = $config->context->get('visited_stages', []);
        $visited[] = 2;
        $config->context->set('visited_stages', $visited);
        $config->context->set('total_modifications', $config->context->get('total_modifications', 0) + 1);

        return $next($payload, $config);
    });

    // Stage 3: Read and modify context
    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        $visited = $config->context->get('visited_stages', []);
        $visited[] = 3;
        $config->context->set('visited_stages', $visited);
        $config->context->set('total_modifications', $config->context->get('total_modifications', 0) + 1);

        return $next($payload, $config);
    });

    $config = new RuntimeConfig();
    $result = $pipeline->invoke([
        'data' => 'test',
    ], $config);

    // Verify all modifications persisted
    expect($config->context->get('visited_stages'))->toBe([1, 2, 3]);
    expect($config->context->get('total_modifications'))->toBe(3);
});

test('pipeline context can use fill to add multiple settings at once', function (): void {
    $pipeline = new Pipeline();

    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        // Merge multiple settings at once
        $config->context->fill([
            'setting1' => 'value1',
            'setting2' => 'value2',
            'setting3' => 'value3',
        ]);

        return $next($payload, $config);
    });

    $pipeline->pipe(function (mixed $payload, RuntimeConfig $config, Closure $next) {
        // Verify merged settings are available
        expect($config->context->get('setting1'))->toBe('value1');
        expect($config->context->get('setting2'))->toBe('value2');
        expect($config->context->get('setting3'))->toBe('value3');

        // Fill additional settings (should not overwrite existing)
        $config->context->fill([
            'setting4' => 'value4',
        ]);

        return $next($payload, $config);
    });

    $config = new RuntimeConfig(
        context: new Context([
            'existing' => 'preserved',
        ]),
    );

    $result = $pipeline->invoke([
        'data' => 'test',
    ], $config);

    // Verify all settings are present
    expect($config->context->get('existing'))->toBe('preserved');
    expect($config->context->get('setting1'))->toBe('value1');
    expect($config->context->get('setting2'))->toBe('value2');
    expect($config->context->get('setting3'))->toBe('value3');
    expect($config->context->get('setting4'))->toBe('value4');
    expect($config->context->has('setting1'))->toBeTrue();
    expect($config->context->has('nonexistent'))->toBeFalse();
});
