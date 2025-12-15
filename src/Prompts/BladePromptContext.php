<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;

class BladePromptContext
{
    /**
     * @var array<string, mixed>|null
     */
    protected static ?array $config = null;

    /**
     * Start capturing configuration.
     */
    public static function start(): void
    {
        self::$config = [
            'llm' => [
                'provider' => null,
                'model' => null,
                'parameters' => [],
            ],
            'inputSchema' => null,
            'tools' => [],
            'structuredOutput' => null,
            'structuredOutputMode' => StructuredOutputMode::Auto,
        ];
    }

    /**
     * Set the LLM provider and model.
     */
    public static function setLLM(string $provider, ?string $model = null): void
    {
        self::ensureStarted();
        self::$config['llm']['provider'] = $provider;
        self::$config['llm']['model'] = $model;
    }

    /**
     * Set the LLM parameters.
     *
     * @param array<string, mixed> $parameters
     */
    public static function setParameters(array $parameters): void
    {
        self::ensureStarted();
        self::$config['llm']['parameters'] = array_merge(
            self::$config['llm']['parameters'] ?? [],
            $parameters,
        );
    }

    /**
     * Set the input schema.
     *
     * @param array<string, mixed>|ObjectSchema $schema
     */
    public static function setInputSchema(array|ObjectSchema $schema): void
    {
        self::ensureStarted();
        self::$config['inputSchema'] = $schema;
    }

    /**
     * Set the tools.
     *
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     */
    public static function setTools(array $tools): void
    {
        self::ensureStarted();
        self::$config['tools'] = array_merge(self::$config['tools'] ?? [], $tools);
    }

    /**
     * Set the structured output configuration.
     */
    public static function setStructuredOutput(
        ObjectSchema|string $schema,
        ?string $name = null,
        ?string $description = null,
        bool $strict = true,
        StructuredOutputMode $mode = StructuredOutputMode::Auto,
    ): void {
        self::ensureStarted();
        self::$config['structuredOutput'] = $schema;
        self::$config['structuredOutputName'] = $name;
        self::$config['structuredOutputDescription'] = $description;
        self::$config['structuredOutputStrict'] = $strict;
        self::$config['structuredOutputMode'] = $mode;
    }

    /**
     * Get the captured configuration.
     *
     * @return array<string, mixed>
     */
    public static function getConfig(): array
    {
        self::ensureStarted();

        return self::$config;
    }

    /**
     * Clear the captured configuration.
     */
    public static function clear(): void
    {
        self::$config = null;
    }

    /**
     * Check if context has been started.
     */
    public static function isStarted(): bool
    {
        return self::$config !== null;
    }

    /**
     * Ensure context has been started.
     */
    protected static function ensureStarted(): void
    {
        if (! self::isStarted()) {
            self::start();
        }
    }
}
