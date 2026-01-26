<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Closure;
use Cortex\Agents\Agent;
use Cortex\LLM\Contracts\Tool;
use Cortex\Skills\SkillRegistry;
use Cortex\Agents\Prebuilt\SkillsAgent;
use Cortex\Agents\Middleware\SkillMiddleware;

beforeEach(function (): void {
    $this->fixturesPath = __DIR__ . '/../../fixtures/skills';
});

test('it can build an agent with skills directory', function (): void {
    $agent = new SkillsAgent()
        ->withSkillsDirectory($this->fixturesPath)
        ->build();

    expect($agent)->toBeInstanceOf(Agent::class);
    expect($agent->getId())->toBe('skills_agent');
    expect($agent->getName())->toBe('Skills Agent');
});

test('it can build an agent with custom registry', function (): void {
    $registry = new SkillRegistry();
    $registry->registerFromDirectory($this->fixturesPath);

    $agent = new SkillsAgent()
        ->withRegistry($registry)
        ->build();

    expect($agent)->toBeInstanceOf(Agent::class);
    expect($agent->getTools())->toHaveCount(3);
});

test('it provides skill tools', function (): void {
    $agent = new SkillsAgent()
        ->withSkillsDirectory($this->fixturesPath)
        ->build();

    $tools = $agent->getTools();

    expect($tools)->toHaveCount(3);

    $toolNames = array_map(fn(Closure|Tool|string $tool): string => $tool->name(), $tools);
    expect($toolNames)->toContain('list_skills');
    expect($toolNames)->toContain('read_skill');
    expect($toolNames)->toContain('use_skill');
});

test('it has skill middleware configured', function (): void {
    $builder = new SkillsAgent()
        ->withSkillsDirectory($this->fixturesPath);

    $middleware = $builder->middleware();

    expect($middleware)->toHaveCount(1);
    expect($middleware[0])->toBeInstanceOf(SkillMiddleware::class);
});

test('it can configure auto-activate skills', function (): void {
    $builder = new SkillsAgent()
        ->withSkillsDirectory($this->fixturesPath)
        ->withAutoActivateSkills(['create-rule']);

    $middleware = $builder->middleware();

    expect($middleware)->toHaveCount(1);
    expect($middleware[0])->toBeInstanceOf(SkillMiddleware::class);
});

test('it has higher max steps for skill workflows', function (): void {
    $builder = new SkillsAgent();

    expect($builder->maxSteps())->toBe(10);
});

test('it can be created via static make method', function (): void {
    $agent = SkillsAgent::make([
        'skillsDirectory' => $this->fixturesPath,
    ]);

    expect($agent)->toBeInstanceOf(Agent::class);
});

test('builder methods return self for fluent interface', function (): void {
    $builder = new SkillsAgent();

    expect($builder->withSkillsDirectory($this->fixturesPath))->toBe($builder);
    expect($builder->withAutoActivateSkills(['test']))->toBe($builder);
    expect($builder->withRegistry(new SkillRegistry()))->toBe($builder);
});
