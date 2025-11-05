<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Cortex\Agents\Agent get(string $name)
 * @method static void register(\Cortex\Agents\Agent|class-string<\Cortex\Agents\AbstractAgentBuilder> $agent, ?string $nameOverride = null)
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
