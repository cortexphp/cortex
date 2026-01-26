<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use DirectoryIterator;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class ListDirectoryTool extends AbstractTool
{
    /**
     * @param string|null $basePath Optional base path to restrict directory access
     * @param bool $recursive Whether to allow recursive listing
     */
    public function __construct(
        protected ?string $basePath = null,
        protected bool $recursive = false,
    ) {}

    public function name(): string
    {
        return 'list_directory';
    }

    public function description(): string
    {
        return 'List the contents of a directory at the specified path.';
    }

    public function schema(): ObjectSchema
    {
        return Schema::object()->properties(
            Schema::string('path')
                ->description('The path to the directory to list')
                ->required(),
        );
    }

    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        /** @var array<string, mixed> $arguments */
        $arguments = $this->getArguments($toolCall);

        if ($arguments !== []) {
            $this->schema()->validate($arguments);
        }

        /** @var string $path */
        $path = $arguments['path'];

        // Resolve the full path
        $fullPath = $this->resolvePath($path);

        // Validate the path
        $validationError = $this->validatePath($fullPath);

        if ($validationError !== null) {
            return $validationError;
        }

        if (! is_dir($fullPath)) {
            return sprintf('Directory not found: %s', $path);
        }

        if (! is_readable($fullPath)) {
            return sprintf('Directory is not readable: %s', $path);
        }

        $entries = $this->listDirectory($fullPath);

        return [
            'path' => $path,
            'count' => count($entries),
            'entries' => $entries,
        ];
    }

    /**
     * List directory contents.
     *
     * @return array<int, array{name: string, type: string, size: int|null}>
     */
    protected function listDirectory(string $path): array
    {
        $entries = [];
        $iterator = new DirectoryIterator($path);

        foreach ($iterator as $item) {
            if ($item->isDot()) {
                continue;
            }

            $size = null;

            if ($item->isFile()) {
                $fileSize = $item->getSize();
                $size = $fileSize !== false ? $fileSize : null;
            }

            $entry = [
                'name' => $item->getFilename(),
                'type' => $item->isDir() ? 'directory' : 'file',
                'size' => $size,
            ];

            $entries[] = $entry;
        }

        // Sort entries: directories first, then files, both alphabetically
        usort($entries, function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'directory' ? -1 : 1;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $entries;
    }

    /**
     * Resolve the full path from a relative or absolute path.
     */
    protected function resolvePath(string $path): string
    {
        if ($this->basePath === null) {
            return $path;
        }

        // If the path is absolute, use it directly (but validate against basePath)
        if (str_starts_with($path, '/')) {
            return $path;
        }

        // Otherwise, resolve relative to basePath
        return rtrim($this->basePath, '/') . '/' . $path;
    }

    /**
     * Validate the path for security.
     */
    protected function validatePath(string $fullPath): ?string
    {
        // Check for directory traversal attempts
        $realPath = realpath($fullPath);

        if ($realPath === false) {
            // Directory doesn't exist, but we'll handle that later
            return null;
        }

        // If basePath is set, ensure the directory is within it
        if ($this->basePath !== null) {
            $realBasePath = realpath($this->basePath);

            if ($realBasePath !== false && ! str_starts_with($realPath, $realBasePath)) {
                return 'Access denied: path is outside the allowed directory';
            }
        }

        return null;
    }
}
