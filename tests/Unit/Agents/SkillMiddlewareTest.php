<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Cortex\Pipeline\Context;
use Cortex\Skills\SkillRegistry;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Tools\Prebuilt\UseSkillTool;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Agents\Middleware\SkillMiddleware;
use Cortex\LLM\Data\Messages\MessageCollection;

beforeEach(function (): void {
    $this->fixturesPath = __DIR__ . '/../../fixtures/skills';
    $this->registry = new SkillRegistry();
    $this->registry->registerFromDirectory($this->fixturesPath);
});

test('it passes through when no skills are active', function (): void {
    $middleware = new SkillMiddleware($this->registry);
    $config = new RuntimeConfig(context: new Context());

    $payload = [
        'messages' => new MessageCollection(),
    ];
    $nextCalled = false;

    $result = $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$nextCalled) {
        $nextCalled = true;

        return $p;
    });

    expect($nextCalled)->toBeTrue();
    expect($result)->toBe($payload);
});

test('it injects skill instructions when skills are active', function (): void {
    $middleware = new SkillMiddleware($this->registry);
    $config = new RuntimeConfig(context: new Context([
        UseSkillTool::ACTIVE_SKILLS_KEY => [
            'create-rule' => true,
        ],
    ]));

    $payload = [
        'messages' => new MessageCollection(),
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    expect($resultPayload)->toHaveKey('skill_instructions');
    expect($resultPayload['skill_instructions'])->toContain('<active_skills>');
    expect($resultPayload['skill_instructions'])->toContain('<skill name="create-rule">');
    expect($resultPayload['skill_instructions'])->toContain('# Create Rule Skill');
});

test('it auto-activates configured skills', function (): void {
    $middleware = new SkillMiddleware($this->registry, ['code-review']);
    $config = new RuntimeConfig(context: new Context());

    $payload = [
        'messages' => new MessageCollection(),
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    expect($resultPayload)->toHaveKey('skill_instructions');
    expect($resultPayload['skill_instructions'])->toContain('<skill name="code-review">');
});

test('it combines auto-activated and manually activated skills', function (): void {
    $middleware = new SkillMiddleware($this->registry, ['code-review']);
    $config = new RuntimeConfig(context: new Context([
        UseSkillTool::ACTIVE_SKILLS_KEY => [
            'create-rule' => true,
        ],
    ]));

    $payload = [
        'messages' => new MessageCollection(),
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    expect($resultPayload['skill_instructions'])->toContain('<skill name="create-rule">');
    expect($resultPayload['skill_instructions'])->toContain('<skill name="code-review">');
});

test('it ignores non-existent auto-activated skills', function (): void {
    $middleware = new SkillMiddleware($this->registry, ['nonexistent-skill']);
    $config = new RuntimeConfig(context: new Context());

    $payload = [
        'messages' => new MessageCollection(),
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    // Should pass through without modifications since skill doesn't exist
    expect($resultPayload)->toBe($payload);
});

test('it inserts skill message after existing system messages', function (): void {
    $middleware = new SkillMiddleware($this->registry);
    $config = new RuntimeConfig(context: new Context([
        UseSkillTool::ACTIVE_SKILLS_KEY => [
            'create-rule' => true,
        ],
    ]));

    $messages = new MessageCollection([
        new SystemMessage('You are a helpful assistant.'),
        new UserMessage('Hello'),
    ]);
    $payload = [
        'messages' => $messages,
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    expect($resultPayload['messages'])->toBeInstanceOf(MessageCollection::class);
    expect($resultPayload['messages']->count())->toBe(3);

    // First message should be the original system message
    expect($resultPayload['messages'][0])->toBeInstanceOf(SystemMessage::class);
    expect($resultPayload['messages'][0]->content)->toBe('You are a helpful assistant.');

    // Second message should be the skill instructions
    expect($resultPayload['messages'][1])->toBeInstanceOf(SystemMessage::class);
    expect($resultPayload['messages'][1]->content)->toContain('<active_skills>');

    // Third message should be the user message
    expect($resultPayload['messages'][2])->toBeInstanceOf(UserMessage::class);
    expect($resultPayload['messages'][2]->content)->toBe('Hello');
});

test('it inserts at beginning when no system messages exist', function (): void {
    $middleware = new SkillMiddleware($this->registry);
    $config = new RuntimeConfig(context: new Context([
        UseSkillTool::ACTIVE_SKILLS_KEY => [
            'create-rule' => true,
        ],
    ]));

    $messages = new MessageCollection([
        new UserMessage('Hello'),
    ]);
    $payload = [
        'messages' => $messages,
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    expect($resultPayload['messages'])->toBeInstanceOf(MessageCollection::class);
    expect($resultPayload['messages']->count())->toBe(2);

    // First message should be the skill instructions
    expect($resultPayload['messages'][0])->toBeInstanceOf(SystemMessage::class);
    expect($resultPayload['messages'][0]->content)->toContain('<active_skills>');

    // Second message should be the user message
    expect($resultPayload['messages'][1])->toBeInstanceOf(UserMessage::class);
});

test('it inserts after multiple system messages', function (): void {
    $middleware = new SkillMiddleware($this->registry);
    $config = new RuntimeConfig(context: new Context([
        UseSkillTool::ACTIVE_SKILLS_KEY => [
            'create-rule' => true,
        ],
    ]));

    $messages = new MessageCollection([
        new SystemMessage('System instruction 1'),
        new SystemMessage('System instruction 2'),
        new UserMessage('Hello'),
    ]);
    $payload = [
        'messages' => $messages,
    ];
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    expect($resultPayload['messages']->count())->toBe(4);

    // First two should be original system messages
    expect($resultPayload['messages'][0]->content)->toBe('System instruction 1');
    expect($resultPayload['messages'][1]->content)->toBe('System instruction 2');

    // Third should be skill instructions
    expect($resultPayload['messages'][2]->content)->toContain('<active_skills>');

    // Fourth should be user message
    expect($resultPayload['messages'][3])->toBeInstanceOf(UserMessage::class);
});

test('it handles non-array payloads gracefully', function (): void {
    $middleware = new SkillMiddleware($this->registry);
    $config = new RuntimeConfig(context: new Context([
        UseSkillTool::ACTIVE_SKILLS_KEY => [
            'create-rule' => true,
        ],
    ]));

    $payload = 'string payload';
    $resultPayload = null;

    $middleware->beforePrompt($payload, $config, function ($p, $c) use (&$resultPayload) {
        $resultPayload = $p;

        return $p;
    });

    // Non-array payloads should pass through unchanged
    expect($resultPayload)->toBe('string payload');
});
