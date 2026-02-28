<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Skills;

use Cortex\Skills\Skill;
use Cortex\Skills\SkillRegistry;
use Cortex\Exceptions\GenericException;

$fixturesPath = __DIR__ . '/../../fixtures/skills';

test('it can register a skill', function (): void {
    $skill = new Skill(
        name: 'test-skill',
        description: 'A test skill',
        instructions: 'Test instructions',
    );

    $registry = new SkillRegistry();
    $registry->register($skill);

    expect($registry->has('test-skill'))->toBeTrue();
    expect($registry->get('test-skill'))->toBe($skill);
});

test('it can register a skill from a file', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromFile($fixturesPath . '/create-rule/SKILL.md');

    expect($registry->has('create-rule'))->toBeTrue();
    expect($registry->get('create-rule')->description)->toBe('Create Cursor rules for persistent AI guidance');
});

test('it can register skills from a directory', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    expect($registry->count())->toBe(4);
    expect($registry->has('create-rule'))->toBeTrue();
    expect($registry->has('code-review'))->toBeTrue();
    expect($registry->has('no-frontmatter'))->toBeTrue();
});

test('it throws exception when getting non-existent skill', function (): void {
    new SkillRegistry()->get('nonexistent');
})->throws(GenericException::class, 'Skill not found: nonexistent');

test('it can get all registered skills', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    $skills = $registry->all();

    expect($skills)->toBeArray();
    expect($skills)->toHaveCount(4);
    expect($skills)->toHaveKey('create-rule');
    expect($skills)->toHaveKey('code-review');
    expect($skills)->toHaveKey('no-frontmatter');
});

test('it can get all skill names', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    $names = $registry->names();

    expect($names)->toBeArray();
    expect($names)->toContain('create-rule');
    expect($names)->toContain('code-review');
    expect($names)->toContain('no-frontmatter');
});

test('it can get summaries of all skills', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    $summaries = $registry->summaries();

    expect($summaries)->toBeArray();
    expect($summaries)->toHaveCount(4);
    expect($summaries[0])->toHaveKeys(['name', 'description', 'path']);
});

test('it can remove a skill', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    expect($registry->has('create-rule'))->toBeTrue();

    $registry->remove('create-rule');

    expect($registry->has('create-rule'))->toBeFalse();
    expect($registry->count())->toBe(3);
});

test('it can clear all skills', function () use ($fixturesPath): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($fixturesPath);

    expect($registry->count())->toBe(4);

    $registry->clear();

    expect($registry->count())->toBe(0);
});

test('it supports fluent interface', function (): void {
    $skill1 = new Skill('skill-1', 'Skill 1', 'Instructions 1');
    $skill2 = new Skill('skill-2', 'Skill 2', 'Instructions 2');

    $registry = new SkillRegistry();
    $result = $registry
        ->register($skill1)
        ->register($skill2)
        ->remove('skill-1');

    expect($result)->toBe($registry);
    expect($registry->count())->toBe(1);
});
