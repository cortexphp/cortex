<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class ReadFileTool extends AbstractTool
{
    /**
     * @param string|null $basePath Optional base path to restrict file access
     * @param array<int, string> $allowedExtensions Optional list of allowed file extensions
     */
    public function __construct(
        protected ?string $basePath = null,
        protected array $allowedExtensions = [],
    ) {}

    public function name(): string
    {
        return 'read_file';
    }

    public function description(): string
    {
        return 'Read the contents of a file at the specified path.';
    }

    public function schema(): ObjectSchema
    {
        return Schema::object()->properties(
            Schema::string('path')
                ->description('The path to the file to read')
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

        if (! file_exists($fullPath)) {
            return sprintf('File not found: %s', $path);
        }

        if (! is_readable($fullPath)) {
            return sprintf('File is not readable: %s', $path);
        }

        $contents = file_get_contents($fullPath);

        if ($contents === false) {
            return sprintf('Failed to read file: %s', $path);
        }

        return [
            'path' => $path,
            'contents' => $contents,
            'size' => strlen($contents),
        ];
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
            // File doesn't exist, but we'll handle that later
            return null;
        }

        // If basePath is set, ensure the file is within it
        if ($this->basePath !== null) {
            $realBasePath = realpath($this->basePath);

            if ($realBasePath !== false && ! str_starts_with($realPath, $realBasePath)) {
                return 'Access denied: path is outside the allowed directory';
            }
        }

        // Check file extension if restrictions are set
        if ($this->allowedExtensions !== []) {
            $extension = pathinfo($realPath, PATHINFO_EXTENSION);

            if (! in_array(strtolower($extension), array_map(strtolower(...), $this->allowedExtensions), true)) {
                return sprintf(
                    'Access denied: file extension "%s" is not allowed. Allowed extensions: %s',
                    $extension,
                    implode(', ', $this->allowedExtensions),
                );
            }
        }

        return null;
    }
}
