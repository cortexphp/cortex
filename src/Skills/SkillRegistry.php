<?php

declare(strict_types=1);

namespace Cortex\Skills;

use Cortex\Exceptions\GenericException;

class SkillRegistry
{
    /**
     * @var array<string, Skill>
     */
    protected array $skills = [];

    public function __construct(
        protected ?SkillLoader $loader = new SkillLoader(),
    ) {}

    /**
     * Register a skill.
     */
    public function register(Skill $skill): self
    {
        $this->skills[$skill->name] = $skill;

        return $this;
    }

    /**
     * Register a skill from a file path.
     */
    public function registerFromFile(string $path): self
    {
        return $this->register($this->loader->load($path));
    }

    /**
     * Register all skills from a directory.
     */
    public function registerFromDirectory(string $directory, string $pattern = 'SKILL.md'): self
    {
        $skills = $this->loader->loadFromDirectory($directory, $pattern);

        foreach ($skills as $skill) {
            $this->register($skill);
        }

        return $this;
    }

    /**
     * Get a skill by name.
     *
     * @throws GenericException
     */
    public function get(string $name): Skill
    {
        if (! $this->has($name)) {
            throw new GenericException(sprintf('Skill not found: %s', $name));
        }

        return $this->skills[$name];
    }

    /**
     * Check if a skill exists.
     */
    public function has(string $name): bool
    {
        return isset($this->skills[$name]);
    }

    /**
     * Get all registered skills.
     *
     * @return array<string, Skill>
     */
    public function all(): array
    {
        return $this->skills;
    }

    /**
     * Get all skill names.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->skills);
    }

    /**
     * Get summaries of all skills.
     *
     * @return array<int, array{name: string, description: string, path: string|null}>
     */
    public function summaries(): array
    {
        return array_values(
            array_map(
                fn(Skill $skill): array => $skill->toSummary(),
                $this->skills,
            ),
        );
    }

    /**
     * Get the count of registered skills.
     */
    public function count(): int
    {
        return count($this->skills);
    }

    /**
     * Remove a skill from the registry.
     */
    public function remove(string $name): self
    {
        unset($this->skills[$name]);

        return $this;
    }

    /**
     * Clear all skills from the registry.
     */
    public function clear(): self
    {
        $this->skills = [];

        return $this;
    }
}
