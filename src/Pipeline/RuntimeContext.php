<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

/**
 * Runtime context that is passed through pipeline stages.
 * Allows stages to access shared runtime settings and configuration.
 */
class RuntimeContext
{
    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(
        protected array $settings = [],
    ) {}

    /**
     * Get a setting value by key.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /**
     * Set a setting value.
     *
     * @return $this
     */
    public function set(string $key, mixed $value): self
    {
        $this->settings[$key] = $value;

        return $this;
    }

    /**
     * Check if a setting exists.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->settings);
    }

    /**
     * Get all settings.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->settings;
    }

    /**
     * Merge additional settings into the context.
     *
     * @param array<string, mixed> $settings
     *
     * @return $this
     */
    public function merge(array $settings): self
    {
        $this->settings = array_merge($this->settings, $settings);

        return $this;
    }
}
