<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Cortex\Agents\Agent get(string $name)
 * @method static void register(string $name, \Cortex\Agents\Agent|string $agent)
 * @method static bool has(string $name)
 * @method static array<int, string> names()
 *
 * @see \Cortex\Agents\Registry
 */
class AgentRegistry extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cortex.agent_registry';
    }
}
