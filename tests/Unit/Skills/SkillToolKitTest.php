<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Skills;

use Cortex\Pipeline\Context;
use Cortex\LLM\Contracts\Tool;
use Cortex\Skills\SkillRegistry;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Tools\Prebuilt\UseSkillTool;
use Cortex\Tools\ToolKits\SkillToolKit;
use Cortex\Tools\Prebuilt\ReadSkillTool;
use Cortex\Tools\Prebuilt\ListSkillsTool;

$fixturesPath = __DIR__ . '/../../fixtures/skills';

test('it can create a toolkit from a directory path', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);

    expect($toolkit->getRegistry()->count())->toBe(4);
});

test('it can create a toolkit from a registry', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    $toolkit = new SkillToolKit($registry);

    expect($toolkit->getRegistry())->toBe($registry);
});

test('it provides three tools', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();

    expect($tools)->toHaveCount(4);
    expect($tools[0])->toBeInstanceOf(ListSkillsTool::class);
    expect($tools[1])->toBeInstanceOf(ReadSkillTool::class);
    expect($tools[2])->toBeInstanceOf(UseSkillTool::class);
});

test('all tools implement Tool interface', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();

    foreach ($tools as $tool) {
        expect($tool)->toBeInstanceOf(Tool::class);
    }
});

test('list_skills tool returns all skills', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();
    $listTool = $tools[0];

    expect($listTool->name())->toBe('list_skills');

    $result = $listTool->invoke();

    expect($result)->toBeArray();
    expect($result['count'])->toBe(4);
    expect($result['skills'])->toHaveCount(4);
});

test('read_skill tool returns skill content', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();
    $readTool = $tools[1];

    expect($readTool->name())->toBe('read_skill');

    $result = $readTool->invoke([
        'name' => 'create-rule',
    ]);

    expect($result)->toBeArray();
    expect($result['name'])->toBe('create-rule');
    expect($result['description'])->toBe('Create Cursor rules for persistent AI guidance');
    expect($result['instructions'])->toContain('# Create Rule Skill');
});

test('read_skill tool returns error for unknown skill', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();
    $readTool = $tools[1];

    $result = $readTool->invoke([
        'name' => 'nonexistent',
    ]);

    expect($result)->toBeString();
    expect($result)->toContain('Skill not found: nonexistent');
});

test('use_skill tool activates a skill', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();
    $useTool = $tools[2];

    expect($useTool->name())->toBe('use_skill');

    $config = new RuntimeConfig(context: new Context());
    $result = $useTool->invoke([
        'name' => 'create-rule',
    ], $config);

    expect($result)->toBeArray();
    expect($result['activated'])->toBeTrue();
    expect($result['name'])->toBe('create-rule');
    expect($result['instructions'])->toContain('# Create Rule Skill');

    // Check that the skill was added to the context
    $activeSkills = $config->context->get(UseSkillTool::ACTIVE_SKILLS_KEY);
    expect($activeSkills)->toHaveKey('create-rule');
    expect($activeSkills['create-rule'])->toBeTrue();
});

test('use_skill tool returns error for unknown skill', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();
    $useTool = $tools[2];

    $result = $useTool->invoke([
        'name' => 'nonexistent',
    ]);

    expect($result)->toBeString();
    expect($result)->toContain('Skill not found: nonexistent');
});

test('tools have proper schemas', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();

    // list_skills has no required parameters
    expect($tools[0]->schema()->getPropertyKeys())->toBe([]);

    // read_skill requires name
    expect($tools[1]->schema()->getPropertyKeys())->toBe(['name']);

    // use_skill requires name
    expect($tools[2]->schema()->getPropertyKeys())->toBe(['name']);
});

test('tools have proper descriptions', function () use ($fixturesPath): void {
    $toolkit = new SkillToolKit($fixturesPath);
    $tools = $toolkit->getTools();

    expect($tools[0]->description())->toContain('List all available skills');
    expect($tools[1]->description())->toContain('Read a skill');
    expect($tools[2]->description())->toContain('Activate a skill');
});
