<?php

declare(strict_types=1);

namespace Cortex\Skills;

readonly class Skill
{
    /**
     * @param array<string, mixed> $metadata Additional metadata from frontmatter
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $instructions,
        public ?string $path = null,
        public array $metadata = [],
    ) {}

    /**
     * Get a metadata value using dot notation.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->metadata, $key, $default);
    }

    /**
     * Get the full content of the skill (instructions).
     */
    public function getContent(): string
    {
        return $this->instructions;
    }

    /**
     * Get a summary of the skill for listing purposes.
     *
     * @return array{name: string, description: string, path: string|null}
     */
    public function toSummary(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'path' => $this->path,
        ];
    }
}
