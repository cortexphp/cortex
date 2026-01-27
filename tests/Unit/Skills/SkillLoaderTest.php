<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Skills;

use Cortex\Skills\Skill;
use Cortex\Skills\SkillLoader;
use Cortex\Exceptions\GenericException;

beforeEach(function (): void {
    $this->loader = new SkillLoader();
    $this->fixturesPath = __DIR__ . '/../../fixtures/skills';
});

test('it can load a skill from a file with frontmatter', function (): void {
    $skill = $this->loader->load($this->fixturesPath . '/create-rule/SKILL.md');

    expect($skill)->toBeInstanceOf(Skill::class);
    expect($skill->name)->toBe('create-rule');
    expect($skill->description)->toBe('Create Cursor rules for persistent AI guidance');
    expect($skill->instructions)->toContain('# Create Rule Skill');
    expect($skill->instructions)->toContain('When the user wants to create a rule');
    expect($skill->path)->toBe($this->fixturesPath . '/create-rule/SKILL.md');
});

test('it can load skill metadata from frontmatter', function (): void {
    $skill = $this->loader->load($this->fixturesPath . '/create-rule/SKILL.md');

    expect($skill->metadata)->toHaveKey('author');
    expect($skill->metadata)->toHaveKey('version');
    expect($skill->get('author'))->toBe('cortex');
    expect($skill->get('version'))->toBe('1.0.0');
});

test('it infers skill name from directory when frontmatter is missing', function (): void {
    $skill = $this->loader->load($this->fixturesPath . '/no-frontmatter/SKILL.md');

    expect($skill->name)->toBe('no-frontmatter');
    expect($skill->description)->toBe('');
    expect($skill->instructions)->toContain('# Simple Skill');
});

test('it throws exception when file does not exist', function (): void {
    $this->loader->load('/nonexistent/path/SKILL.md');
})->throws(GenericException::class, 'Skill file not found');

test('it can load all skills from a directory', function (): void {
    $skills = $this->loader->loadFromDirectory($this->fixturesPath);

    expect($skills)->toBeArray();
    expect($skills)->toHaveCount(4);
    expect($skills)->toHaveKey('create-rule');
    expect($skills)->toHaveKey('code-review');
    expect($skills)->toHaveKey('no-frontmatter');
});

test('it throws exception when directory does not exist', function (): void {
    $this->loader->loadFromDirectory('/nonexistent/directory');
})->throws(GenericException::class, 'Skills directory not found');

test('skill provides content via getContent method', function (): void {
    $skill = $this->loader->load($this->fixturesPath . '/create-rule/SKILL.md');

    expect($skill->getContent())->toBe($skill->instructions);
});

test('skill provides summary for listing', function (): void {
    $skill = $this->loader->load($this->fixturesPath . '/create-rule/SKILL.md');

    $summary = $skill->toSummary();

    expect($summary)->toBe([
        'name' => 'create-rule',
        'description' => 'Create Cursor rules for persistent AI guidance',
        'path' => $this->fixturesPath . '/create-rule/SKILL.md',
    ]);
});

test('skill get method returns default for missing keys', function (): void {
    $skill = $this->loader->load($this->fixturesPath . '/create-rule/SKILL.md');

    expect($skill->get('nonexistent'))->toBeNull();
    expect($skill->get('nonexistent', 'default'))->toBe('default');
});
