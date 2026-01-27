<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Skills;

use Cortex\Skills\Skill;
use Cortex\Skills\SkillRegistry;
use Cortex\Exceptions\GenericException;

beforeEach(function (): void {
    $this->registry = new SkillRegistry();
    $this->fixturesPath = __DIR__ . '/../../fixtures/skills';
});

test('it can register a skill', function (): void {
    $skill = new Skill(
        name: 'test-skill',
        description: 'A test skill',
        instructions: 'Test instructions',
    );

    $this->registry->register($skill);

    expect($this->registry->has('test-skill'))->toBeTrue();
    expect($this->registry->get('test-skill'))->toBe($skill);
});

test('it can register a skill from a file', function (): void {
    $this->registry->registerFromFile($this->fixturesPath . '/create-rule/SKILL.md');

    expect($this->registry->has('create-rule'))->toBeTrue();
    expect($this->registry->get('create-rule')->description)->toBe('Create Cursor rules for persistent AI guidance');
});

test('it can register skills from a directory', function (): void {
    $this->registry->registerFromDirectory($this->fixturesPath);

    expect($this->registry->count())->toBe(4);
    expect($this->registry->has('create-rule'))->toBeTrue();
    expect($this->registry->has('code-review'))->toBeTrue();
    expect($this->registry->has('no-frontmatter'))->toBeTrue();
});

test('it throws exception when getting non-existent skill', function (): void {
    $this->registry->get('nonexistent');
})->throws(GenericException::class, 'Skill not found: nonexistent');

test('it can get all registered skills', function (): void {
    $this->registry->registerFromDirectory($this->fixturesPath);

    $skills = $this->registry->all();

    expect($skills)->toBeArray();
    expect($skills)->toHaveCount(4);
    expect($skills)->toHaveKey('create-rule');
    expect($skills)->toHaveKey('code-review');
    expect($skills)->toHaveKey('no-frontmatter');
});

test('it can get all skill names', function (): void {
    $this->registry->registerFromDirectory($this->fixturesPath);

    $names = $this->registry->names();

    expect($names)->toBeArray();
    expect($names)->toContain('create-rule');
    expect($names)->toContain('code-review');
    expect($names)->toContain('no-frontmatter');
});

test('it can get summaries of all skills', function (): void {
    $this->registry->registerFromDirectory($this->fixturesPath);

    $summaries = $this->registry->summaries();

    expect($summaries)->toBeArray();
    expect($summaries)->toHaveCount(4);
    expect($summaries[0])->toHaveKeys(['name', 'description', 'path']);
});

test('it can remove a skill', function (): void {
    $this->registry->registerFromDirectory($this->fixturesPath);

    expect($this->registry->has('create-rule'))->toBeTrue();

    $this->registry->remove('create-rule');

    expect($this->registry->has('create-rule'))->toBeFalse();
    expect($this->registry->count())->toBe(3);
});

test('it can clear all skills', function (): void {
    $this->registry->registerFromDirectory($this->fixturesPath);

    expect($this->registry->count())->toBe(4);

    $this->registry->clear();

    expect($this->registry->count())->toBe(0);
});

test('it supports fluent interface', function (): void {
    $skill1 = new Skill('skill-1', 'Skill 1', 'Instructions 1');
    $skill2 = new Skill('skill-2', 'Skill 2', 'Instructions 2');

    $result = $this->registry
        ->register($skill1)
        ->register($skill2)
        ->remove('skill-1');

    expect($result)->toBe($this->registry);
    expect($this->registry->count())->toBe(1);
});
