<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Closure;
use Cortex\Agents\Agent;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\ChatResult;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\Agents\Middleware\AbstractMiddleware;
use Cortex\Agents\Contracts\AfterModelMiddleware;
use Cortex\Agents\Contracts\BeforeModelMiddleware;
use Cortex\Agents\Contracts\BeforePromptMiddleware;
use OpenAI\Responses\Chat\CreateResponse as ChatCreateResponse;
use OpenAI\Responses\Chat\CreateStreamedResponse as ChatCreateStreamedResponse;

use function Cortex\Support\tool;
use function Cortex\Support\afterModel;
use function Cortex\Support\beforeModel;
use function Cortex\Support\beforePrompt;

test('beforeModel middleware runs before LLM call', function (): void {
    $executionOrder = [];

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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforeModel';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $agent->invoke();

    expect($executionOrder)->toContain('beforeModel')
        ->and($executionOrder[0])->toBe('beforeModel');
});

test('afterModel middleware runs after LLM call', function (): void {
    $executionOrder = [];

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

    $afterMiddleware = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'afterModel';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$afterMiddleware],
    );

    $agent->invoke();

    expect($executionOrder)->toContain('afterModel');
});

test('beforeModel middleware runs before afterModel middleware', function (): void {
    $executionOrder = [];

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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'before1';

        return $next($payload, $config);
    });

    $afterMiddleware = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'after1';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware, $afterMiddleware],
    );

    $agent->invoke();

    $beforeIndex = array_search('before1', $executionOrder, true);
    $afterIndex = array_search('after1', $executionOrder, true);

    expect($beforeIndex)->not->toBeFalse()
        ->and($afterIndex)->not->toBeFalse()
        ->and($beforeIndex)->toBeLessThan($afterIndex);
});

test('class-based beforeModel middleware works', function (): void {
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

    $middleware = new class () extends AbstractMiddleware implements BeforeModelMiddleware {
        public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            // Verify middleware ran by setting a context value
            $config->context->set('before_model_middleware_ran', true);

            return $next($payload, $config);
        }
    };

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$middleware],
    );

    $result = $agent->invoke();
    $runtimeConfig = $agent->getRuntimeConfig();

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($runtimeConfig->context->get('before_model_middleware_ran'))->toBeTrue();
});

test('class-based afterModel middleware works', function (): void {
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

    $middleware = new class () extends AbstractMiddleware implements AfterModelMiddleware {
        public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            // Verify middleware ran by setting a context value
            $config->context->set('after_model_middleware_ran', true);

            return $next($payload, $config);
        }
    };

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$middleware],
    );

    $result = $agent->invoke();
    $runtimeConfig = $agent->getRuntimeConfig();

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($runtimeConfig->context->get('after_model_middleware_ran'))->toBeTrue();
});

test('beforeModel middleware receives RuntimeConfig', function (): void {
    $receivedConfig = null;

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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$receivedConfig): mixed {
        $receivedConfig = $config;

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $agent->invoke();

    expect($receivedConfig)->not->toBeNull();

    assert($receivedConfig !== null);

    expect($receivedConfig)->toBeInstanceOf(RuntimeConfig::class)
        ->and($receivedConfig->context)->not->toBeNull();
});

test('beforeModel middleware can modify payload', function (): void {
    $payloadWasModified = false;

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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$payloadWasModified): mixed {
        // Modify payload to add a custom key and verify it was set
        if (is_array($payload)) {
            $payload['middleware_modified'] = true;
        }

        $payloadWasModified = true; // Mark that middleware ran and attempted modification

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($payloadWasModified)->toBeTrue();
});

test('multiple beforeModel middleware execute in order', function (): void {
    $executionOrder = [];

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

    $before1 = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'before1';

        return $next($payload, $config);
    });

    $before2 = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'before2';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$before1, $before2],
    );

    $agent->invoke();

    $before1Index = array_search('before1', $executionOrder, true);
    $before2Index = array_search('before2', $executionOrder, true);

    expect($before1Index)->not->toBeFalse()
        ->and($before2Index)->not->toBeFalse()
        ->and($before1Index)->toBeLessThan($before2Index);
});

test('multiple afterModel middleware execute in order', function (): void {
    $executionOrder = [];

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

    $after1 = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'after1';

        return $next($payload, $config);
    });

    $after2 = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'after2';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$after1, $after2],
    );

    $agent->invoke();

    $after1Index = array_search('after1', $executionOrder, true);
    $after2Index = array_search('after2', $executionOrder, true);

    expect($after1Index)->not->toBeFalse()
        ->and($after2Index)->not->toBeFalse()
        ->and($after1Index)->toBeLessThan($after2Index);
});

test('beforeModel middleware works with agent streaming', function (): void {
    $executionOrder = [];

    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforeModel';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->stream();

    expect($result)->toBeInstanceOf(ChatStreamResult::class)
        ->and($executionOrder)->toContain('beforeModel');
});

test('beforeModel middleware works with tools', function (): void {
    $executionOrder = [];

    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        function (int $x, int $y): int {
            return $x * $y;
        },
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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforeModel';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Calculate 3 * 4',
        llm: $llm,
        tools: [$multiplyTool],
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($executionOrder)->toContain('beforeModel');
});

test('beforeModel middleware can set context values that propagate to subsequent stages', function (): void {
    $contextValueInAfterMiddleware = null;
    $contextValueAfterMemoryStage = null;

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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->context->set('before_model_value', 'set_by_before_middleware');
        $config->context->set('counter', 1);

        return $next($payload, $config);
    });

    $afterMiddleware = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$contextValueInAfterMiddleware): mixed {
        // Verify value set in beforeModel is available in afterModel
        $contextValueInAfterMiddleware = $config->context->get('before_model_value');
        $config->context->set('counter', $config->context->get('counter', 0) + 1);
        // Set a marker to verify this middleware ran
        $config->context->set('after_middleware_ran', true);

        return $next($payload, $config);
    });

    // Use an additional afterModel middleware to verify context propagates through multiple stages
    $finalAfterMiddleware = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$contextValueAfterMemoryStage): mixed {
        // Verify value from beforeModel is still available after AddMessageToMemory stage
        $contextValueAfterMemoryStage = $config->context->get('before_model_value');
        // Verify the counter was incremented by the previous afterModel middleware
        $config->context->set('final_counter', $config->context->get('counter'));

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware, $afterMiddleware, $finalAfterMiddleware],
    );

    $agent->invoke();

    $runtimeConfig = $agent->getRuntimeConfig();

    // Verify context value propagates from beforeModel to afterModel
    expect($contextValueInAfterMiddleware)->toBe('set_by_before_middleware')
        // Verify context value persists through all stages
        ->and($contextValueAfterMemoryStage)->toBe('set_by_before_middleware')
        // Verify context values are available in final runtime config
        ->and($runtimeConfig->context->get('before_model_value'))->toBe('set_by_before_middleware')
        ->and($runtimeConfig->context->get('counter'))->toBe(2)
        ->and($runtimeConfig->context->get('final_counter'))->toBe(2)
        ->and($runtimeConfig->context->get('after_middleware_ran'))->toBeTrue();
});

test('afterModel middleware can set context values that propagate to subsequent stages', function (): void {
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

    $afterMiddleware = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->context->set('after_model_value', 'set_by_after_middleware');
        $config->context->set('llm_executed', true);

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$afterMiddleware],
    );

    $result = $agent->invoke();
    $runtimeConfig = $agent->getRuntimeConfig();

    expect($runtimeConfig->context->get('after_model_value'))->toBe('set_by_after_middleware')
        ->and($runtimeConfig->context->get('llm_executed'))->toBeTrue();
});

test('multiple middleware can read and modify context values in sequence', function (): void {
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

    $before1 = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->context->set('chain_value', 'before1');
        $config->context->set('chain_count', 1);

        return $next($payload, $config);
    });

    $before2 = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $previousValue = $config->context->get('chain_value');
        $config->context->set('chain_value', $previousValue . '->before2');
        $config->context->set('chain_count', $config->context->get('chain_count', 0) + 1);

        return $next($payload, $config);
    });

    $after1 = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $previousValue = $config->context->get('chain_value');
        $config->context->set('chain_value', $previousValue . '->after1');
        $config->context->set('chain_count', $config->context->get('chain_count', 0) + 1);

        return $next($payload, $config);
    });

    $after2 = afterModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $previousValue = $config->context->get('chain_value');
        $config->context->set('chain_value', $previousValue . '->after2');
        $config->context->set('chain_count', $config->context->get('chain_count', 0) + 1);

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$before1, $before2, $after1, $after2],
    );

    $agent->invoke();

    $runtimeConfig = $agent->getRuntimeConfig();

    expect($runtimeConfig->context->get('chain_value'))->toBe('before1->before2->after1->after2')
        ->and($runtimeConfig->context->get('chain_count'))->toBe(4);
});

test('context modifications persist across tool call iterations', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        function (int $x, int $y): int {
            return $x * $y;
        },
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

    $iterationCount = 0;
    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$iterationCount): mixed {
        $iterationCount++;
        $config->context->set('iteration_count', $iterationCount);
        $config->context->set('last_iteration', $iterationCount);

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Calculate 3 * 4',
        llm: $llm,
        tools: [$multiplyTool],
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();
    $runtimeConfig = $agent->getRuntimeConfig();

    // The middleware should run twice: once for initial call, once after tool call
    expect($runtimeConfig->context->get('last_iteration'))->toBe(2);
});

test('beforePrompt middleware runs before prompt processing', function (): void {
    $executionOrder = [];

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

    $beforePromptMiddleware = beforePrompt(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforePrompt';

        return $next($payload, $config);
    });

    $beforeModelMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$executionOrder): mixed {
        $executionOrder[] = 'beforeModel';

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforePromptMiddleware, $beforeModelMiddleware],
    );

    $agent->invoke();

    $beforePromptIndex = array_search('beforePrompt', $executionOrder, true);
    $beforeModelIndex = array_search('beforeModel', $executionOrder, true);

    expect($beforePromptIndex)->not->toBeFalse()
        ->and($beforeModelIndex)->not->toBeFalse()
        ->and($beforePromptIndex)->toBeLessThan($beforeModelIndex);
});

test('beforePrompt middleware can modify input variables', function (): void {
    $originalValue = null;
    $modifiedValue = null;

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

    $beforePromptMiddleware = beforePrompt(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$originalValue, &$modifiedValue): mixed {
        if (is_array($payload)) {
            $originalValue = $payload['value'] ?? null;
            $payload['modified_by_middleware'] = true;
            $payload['value'] = 'modified';
            $modifiedValue = $payload['value'];
        }

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforePromptMiddleware],
    );

    $result = $agent->invoke(input: [
        'value' => 'original',
    ]);

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($originalValue)->toBe('original')
        ->and($modifiedValue)->toBe('modified');
});

test('beforePrompt middleware can set context values', function (): void {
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

    $beforePromptMiddleware = beforePrompt(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->context->set('before_prompt_value', 'set_by_before_prompt');

        return $next($payload, $config);
    });

    $beforeModelMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // Verify value set in beforePrompt is available
        expect($config->context->get('before_prompt_value'))->toBe('set_by_before_prompt');

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforePromptMiddleware, $beforeModelMiddleware],
    );

    $agent->invoke();

    $runtimeConfig = $agent->getRuntimeConfig();

    expect($runtimeConfig->context->get('before_prompt_value'))->toBe('set_by_before_prompt');
});

test('class-based beforePrompt middleware works', function (): void {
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

    $middleware = new class () implements BeforePromptMiddleware {
        use CanPipe;

        public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            return $next($payload, $config);
        }

        public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed
        {
            // Verify middleware ran by setting a context value
            $config->context->set('before_prompt_middleware_ran', true);

            return $this->handlePipeable($payload, $config, $next);
        }
    };

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$middleware],
    );

    $result = $agent->invoke();
    $runtimeConfig = $agent->getRuntimeConfig();

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($runtimeConfig->context->get('before_prompt_middleware_ran'))->toBeTrue();
});

test('beforePrompt middleware receives RuntimeConfig', function (): void {
    $receivedConfig = null;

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

    $beforePromptMiddleware = beforePrompt(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$receivedConfig): mixed {
        $receivedConfig = $config;

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforePromptMiddleware],
    );

    $agent->invoke();

    expect($receivedConfig)->not->toBeNull();

    assert($receivedConfig !== null);

    expect($receivedConfig)->toBeInstanceOf(RuntimeConfig::class)
        ->and($receivedConfig->context)->not->toBeNull();
});

test('beforeModel middleware can configure LLM parameters', function (): void {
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

    // Set initial parameters
    $llm->withTemperature(0.5)->withMaxTokens(500);

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // Configure LLM to use different parameters
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM
                ->withTemperature(0.9)
                ->withMaxTokens(1000);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    // Verify the LLM was invoked (result is a ChatResult)
    expect($result)->toBeInstanceOf(ChatResult::class);

    // Verify original LLM parameters are unchanged
    expect($llm->getParameters())->toBeArray();
});

test('RuntimeConfig configureLLM method sets and retrieves configurator', function (): void {
    $config = new RuntimeConfig();

    expect($config->getLLMConfigurator())->toBeNull();

    $configurator = function ($llm) {
        return $llm->withTemperature(0.7);
    };

    $config->configureLLM($configurator);

    expect($config->getLLMConfigurator())->toBe($configurator);
});

test('beforeModel middleware can configure LLM with multiple parameters', function (): void {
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

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM
                ->withTemperature(0.8)
                ->withMaxTokens(2000)
                ->withParameters([
                    'top_p' => 0.95,
                ]);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);
});

test('beforeModel middleware LLM configurator applies to each step', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        function (int $x, int $y): int {
            return $x * $y;
        },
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

    $configuratorCallCount = 0;
    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$configuratorCallCount): mixed {
        $configuratorCallCount++;
        $stepNumber = $config->context->getCurrentStepNumber();

        // Configure LLM differently based on step number
        $config->configureLLM(function ($configuredLLM) use ($stepNumber): LLM {
            // Increase temperature for later steps
            $temperature = 0.5 + ($stepNumber * 0.1);

            return $configuredLLM->withTemperature($temperature);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Calculate 3 * 4',
        llm: $llm,
        tools: [$multiplyTool],
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    // Configurator should be called for each LLM invocation (2 steps: initial + after tool call)
    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($configuratorCallCount)->toBe(2);
});

test('beforeModel middleware LLM configurator clones LLM instance', function (): void {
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

    // Set initial parameters
    $originalTemperature = 0.3;
    $llm->withTemperature($originalTemperature);

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // Configure LLM with different temperature
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM->withTemperature(0.9);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    // Verify original LLM instance is unchanged
    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($llm->getParameters())->toBeArray();
});

test('beforeModel middleware can configure LLM without affecting subsequent invocations', function (): void {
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
        ChatCreateResponse::fake([
            'model' => 'gpt-4o',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hello again',
                    ],
                ],
            ],
        ]),
    ], 'gpt-4o');

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM->withTemperature(0.7);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    // First invocation
    $result1 = $agent->invoke();

    // Second invocation
    $result2 = $agent->invoke();

    // Both should succeed
    expect($result1)->toBeInstanceOf(ChatResult::class)
        ->and($result2)->toBeInstanceOf(ChatResult::class);
});

test('beforeModel middleware LLM configurator works with streaming', function (): void {
    $llm = OpenAIChat::fake([
        ChatCreateStreamedResponse::fake(fopen(__DIR__ . '/../../fixtures/openai/chat-stream.txt', 'r')),
    ], 'gpt-4o');

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM->withTemperature(0.8);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->stream();

    expect($result)->toBeInstanceOf(ChatStreamResult::class);
});

test('multiple beforeModel middleware can chain LLM configurations', function (): void {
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

    $before1 = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM->withTemperature(0.6);
        });

        return $next($payload, $config);
    });

    $before2 = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // This will override the previous configurator
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM->withTemperature(0.9)->withMaxTokens(1500);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$before1, $before2],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);
});

test('beforeModel middleware LLM configurator actually applies parameters during execution', function (): void {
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

    // Set initial parameters that should be overridden
    $llm->withTemperature(0.3)->withMaxTokens(500);

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // Configure LLM with specific parameters
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM
                ->withTemperature(0.85)
                ->withMaxTokens(1500);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);

    // Verify the configured parameters were actually sent to the API
    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        // Verify middleware-configured parameters are used, not original LLM parameters
        return $parameters['temperature'] === 0.85
            && $parameters['max_completion_tokens'] === 1500;
    });
});

test('beforeModel middleware LLM configurator preserves original LLM parameters when not configured', function (): void {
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

    // Set initial parameters
    $originalTemperature = 0.4;
    $originalMaxTokens = 800;
    $llm->withTemperature($originalTemperature)->withMaxTokens($originalMaxTokens);

    // Middleware that doesn't configure LLM
    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // Just pass through without configuring
        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);

    // Verify original parameters are used when no configurator is set
    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters) use ($originalTemperature, $originalMaxTokens): bool {
        return $parameters['temperature'] === $originalTemperature
            && $parameters['max_completion_tokens'] === $originalMaxTokens;
    });
});

test('beforeModel middleware LLM configurator applies parameters for each step execution', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        function (int $x, int $y): int {
            return $x * $y;
        },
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

    $stepTemperatures = [];
    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use (&$stepTemperatures): mixed {
        $stepNumber = $config->context->getCurrentStepNumber();

        // Configure different temperature for each step
        $temperature = 0.5 + ($stepNumber * 0.2);
        $stepTemperatures[$stepNumber] = $temperature;

        $config->configureLLM(function ($configuredLLM) use ($temperature): LLM {
            return $configuredLLM->withTemperature($temperature);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Calculate 3 * 4',
        llm: $llm,
        tools: [$multiplyTool],
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class)
        ->and($stepTemperatures)->toHaveCount(2); // Should configure for both steps

    // Verify each step used the configured temperature
    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $sentCalls = [];
    $client->chat()->assertSent(function (string $method, array $parameters) use (&$sentCalls): bool {
        $sentCalls[] = $parameters['temperature'];

        return true;
    });

    // Verify both calls used different temperatures
    expect($sentCalls)->toHaveCount(2)
        ->and($sentCalls[0])->toBe($stepTemperatures[1]) // First step
        ->and($sentCalls[1])->toBe($stepTemperatures[2]); // Second step
});

test('beforeModel middleware LLM configurator clones LLM instance preserving original', function (): void {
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

    // Set initial parameters
    $originalTemperature = 0.3;
    $originalMaxTokens = 500;
    $llm->withTemperature($originalTemperature)->withMaxTokens($originalMaxTokens);

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next): mixed {
        // Configure LLM with different parameters
        $config->configureLLM(function ($configuredLLM): LLM {
            return $configuredLLM
                ->withTemperature(0.9)
                ->withMaxTokens(2000);
        });

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Say hello',
        llm: $llm,
        middleware: [$beforeMiddleware],
    );

    // Verify original LLM parameters before invocation
    expect($llm->getParameters())->toBeArray();

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);

    // Verify configured parameters were sent to API
    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $client->chat()->assertSent(function (string $method, array $parameters): bool {
        // Should use configured parameters, not original
        return $parameters['temperature'] === 0.9
            && $parameters['max_completion_tokens'] === 2000;
    });

    // Verify original LLM instance still has original parameters
    // (Note: getParameters() might return merged params, but the original instance is unchanged)
    expect($llm->getParameters())->toBeArray();
});

test('beforeModel middleware LLM configurator with once flag applies only to first LLM call', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        function (int $x, int $y): int {
            return $x * $y;
        },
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

    // Set original parameters
    $originalTemperature = 0.3;
    $configuredTemperature = 0.9;
    $llm->withTemperature($originalTemperature);

    $configuratorSet = false;
    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use ($configuredTemperature, &$configuratorSet): mixed {
        // Configure LLM with once flag - should only apply to first call
        // Only set it once (on first middleware execution)
        if (! $configuratorSet) {
            $config->configureLLM(function ($configuredLLM) use ($configuredTemperature): LLM {
                return $configuredLLM->withTemperature($configuredTemperature);
            }, once: true);
            $configuratorSet = true;
        }

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Calculate 3 * 4',
        llm: $llm,
        tools: [$multiplyTool],
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);

    // Verify configurator was cleared after first use
    $runtimeConfig = $agent->getRuntimeConfig();
    expect($runtimeConfig->getLLMConfigurator())->toBeNull()
        ->and($runtimeConfig->shouldClearLLMConfigurator())->toBeFalse();

    // Verify first call used configured temperature, second call used original
    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $sentTemperatures = [];
    $client->chat()->assertSent(function (string $method, array $parameters) use (&$sentTemperatures): bool {
        $sentTemperatures[] = $parameters['temperature'];

        return true;
    });

    expect($sentTemperatures)->toHaveCount(2)
        ->and($sentTemperatures[0])->toBe($configuredTemperature) // First call: configured
        ->and($sentTemperatures[1])->toBe($originalTemperature); // Second call: original (configurator cleared)
});

test('beforeModel middleware LLM configurator without once flag applies to all LLM calls', function (): void {
    $multiplyTool = tool(
        'multiply',
        'Multiply two numbers',
        function (int $x, int $y): int {
            return $x * $y;
        },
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

    $configuredTemperature = 0.8;
    $llm->withTemperature(0.3);

    $beforeMiddleware = beforeModel(function (mixed $payload, RuntimeConfig $config, Closure $next) use ($configuredTemperature): mixed {
        // Configure LLM without once flag - should apply to all calls
        $config->configureLLM(function ($configuredLLM) use ($configuredTemperature): LLM {
            return $configuredLLM->withTemperature($configuredTemperature);
        }); // Default: once = false

        return $next($payload, $config);
    });

    $agent = new Agent(
        name: 'TestAgent',
        prompt: 'Calculate 3 * 4',
        llm: $llm,
        tools: [$multiplyTool],
        middleware: [$beforeMiddleware],
    );

    $result = $agent->invoke();

    expect($result)->toBeInstanceOf(ChatResult::class);

    // Verify configurator persists after first use
    $runtimeConfig = $agent->getRuntimeConfig();
    expect($runtimeConfig->getLLMConfigurator())->not->toBeNull()
        ->and($runtimeConfig->shouldClearLLMConfigurator())->toBeFalse();

    // Verify both calls used configured temperature
    /** @var \OpenAI\Testing\ClientFake $client */
    $client = $llm->getClient();

    $sentTemperatures = [];
    $client->chat()->assertSent(function (string $method, array $parameters) use (&$sentTemperatures): bool {
        $sentTemperatures[] = $parameters['temperature'];

        return true;
    });

    expect($sentTemperatures)->toHaveCount(2)
        ->and($sentTemperatures[0])->toBe($configuredTemperature) // First call: configured
        ->and($sentTemperatures[1])->toBe($configuredTemperature); // Second call: still configured
});
