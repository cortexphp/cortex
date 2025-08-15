<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \PhpMcp\Client\Client driver(string $driver = null)
 *
 * @see \Cortex\Mcp\McpServerManager
 */
class McpServer extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cortex.mcp_server';
    }
}
