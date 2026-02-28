<?php

declare(strict_types=1);

namespace Cortex\Skills;

use SplFileInfo;
use Illuminate\Support\Str;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use Cortex\Exceptions\GenericException;
use Spatie\YamlFrontMatter\YamlFrontMatter;

class SkillLoader
{
    /**
     * Load a skill from a file path.
     *
     * @throws GenericException
     */
    public function load(string $path): Skill
    {
        if (! file_exists($path)) {
            throw new GenericException(sprintf('Skill file not found: %s', $path));
        }

        $document = YamlFrontMatter::parseFile($path);

        /** @var string $name */
        $name = $document->matter('name') ?? $this->inferNameFromPath($path);

        /** @var string $description */
        $description = $document->matter('description') ?? '';

        $instructions = trim($document->body());

        // Collect all frontmatter as metadata, excluding name and description
        /** @var array<string, mixed> $allMatter */
        $allMatter = $document->matter();

        /** @var array<string, mixed> $metadata */
        $metadata = collect($allMatter)
            ->except(['name', 'description'])
            ->all();

        return new Skill(
            name: $name,
            description: $description,
            instructions: $instructions,
            path: $path,
            metadata: $metadata,
        );
    }

    /**
     * Load all skills from a directory.
     *
     * @return array<string, Skill>
     */
    public function loadFromDirectory(string $directory, string $pattern = 'SKILL.md'): array
    {
        if (! is_dir($directory)) {
            throw new GenericException(sprintf('Skills directory not found: %s', $directory));
        }

        $skills = [];

        $this->scanDirectory($directory, $pattern, function (string $path) use (&$skills): void {
            $skill = $this->load($path);
            $skills[$skill->name] = $skill;
        });

        return $skills;
    }

    /**
     * Recursively scan a directory for skill files.
     *
     * @param callable(string): void $callback
     */
    protected function scanDirectory(string $directory, string $pattern, callable $callback): void
    {
        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $iterator */
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getFilename() === $pattern) {
                $callback($file->getPathname());
            }
        }
    }

    /**
     * Infer a skill name from its file path.
     */
    protected function inferNameFromPath(string $path): string
    {
        // Get the parent directory name as the skill name
        $directory = dirname($path);
        $name = basename($directory);

        // Convert to kebab-case if needed
        return Str::kebab($name);
    }
}
