<?php

declare(strict_types=1);

namespace Cortex\Tools\ToolKits;

use Cortex\Tools\McpTool;
use PhpMcp\Client\Client;
use Cortex\Contracts\ToolKit;
use Cortex\Facades\McpServer;
use PhpMcp\Client\Model\Definitions\ToolDefinition;

class McpToolKit implements ToolKit
{
    protected Client $client;

    public function __construct(
        protected ?string $server = null,
    ) {
        $this->client = McpServer::driver($this->server);
    }

    /**
     * @return array<array-key, \Cortex\LLM\Contracts\Tool>
     */
    public function getTools(): array
    {
        try {
            $this->client->initialize();
            $tools = $this->client->listTools();

            return collect($tools)
                ->map(fn(ToolDefinition $toolDefinition): McpTool => new McpTool(
                    $toolDefinition->name,
                    $this->server,
                    $toolDefinition,
                ))
                ->all();

        } finally {
            $this->client->disconnect();
        }
    }

    public function __destruct()
    {
        $this->client->disconnect();
    }
}
