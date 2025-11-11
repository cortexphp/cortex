<?php

declare(strict_types=1);

namespace Cortex\Tools;

use PhpMcp\Client\Client;
use Cortex\Facades\McpServer;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeContext;
use Cortex\Exceptions\GenericException;
use Cortex\JsonSchema\Types\ObjectSchema;
use PhpMcp\Client\Model\Content\TextContent;
use PhpMcp\Client\Contracts\ContentInterface;
use PhpMcp\Client\Model\Definitions\ToolDefinition;

class McpTool extends AbstractTool
{
    protected Client $client;

    protected ObjectSchema $schema;

    protected string $description;

    public function __construct(
        protected string $name,
        protected ?string $server = null,
        protected ?ToolDefinition $toolDefinition = null,
    ) {
        $this->client = McpServer::driver($this->server);

        // If a tool definition is provided then we don't need to connect to the MCP server yet.
        $this->toolDefinition ??= $this->getToolDefinition();

        $schema = Schema::from($this->toolDefinition->inputSchema);

        if (! $schema instanceof ObjectSchema) {
            throw new GenericException(sprintf('Schema for tool %s is not an object', $this->name));
        }

        $this->description = $this->toolDefinition->description ?? '';

        if ($toolDefinition->description !== null) {
            $schema->description($toolDefinition->description);
        }

        $this->schema = $schema;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function schema(): ObjectSchema
    {
        return $this->schema;
    }

    /**
     * @param ToolCall|array<string, mixed> $toolCall
     */
    public function invoke(ToolCall|array $toolCall = [], ?RuntimeContext $context = null): mixed
    {
        try {
            $this->client->initialize();

            // Get the arguments from the given tool call.
            $arguments = $this->getArguments($toolCall);

            // Ensure arguments are valid as per the tool's schema (if it has properties).
            if ($this->schema->getPropertyKeys() !== []) {
                $this->schema->validate($arguments);
            }

            $result = $this->client->callTool($this->name, $arguments);
        } finally {
            $this->client->disconnect();
        }

        // Only support text content for now.
        $textContent = collect($result->content)
            ->filter(fn(ContentInterface $item): bool => $item instanceof TextContent)
            ->first();

        return $textContent?->text;
    }

    protected function getToolDefinition(): ToolDefinition
    {
        $this->client->initialize();
        $tools = $this->client->listTools();

        $tool = collect($tools)->firstWhere('name', $this->name);

        if ($tool === null) {
            throw new GenericException(sprintf('Tool [%s] not found in MCP server [%s]', $this->name, $this->server));
        }

        return $tool;
    }

    public function __destruct()
    {
        $this->client->disconnect();
    }
}
