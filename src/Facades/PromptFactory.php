<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Cortex\Prompts\Contracts\PromptFactory driver(string $driver = null)
 * @method static \Cortex\Prompts\Contracts\PromptFactory make(string $name, array<string, mixed> $options = [])
 * @method static string getDefaultDriver()
 *
 * @see \Cortex\Prompts\PromptFactoryManager
 */
class PromptFactory extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cortex.prompt_factory';
    }
}
