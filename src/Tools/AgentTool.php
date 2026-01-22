<?php

declare(strict_types=1);

namespace Cortex\Tools;

use Cortex\Agents\Agent;
use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class AgentTool extends AbstractTool
{
    public function __construct(
        protected Agent $agent,
        protected string $name,
        protected ?string $description = null,
        protected ?ObjectSchema $schema = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description ?? '';
    }

    public function schema(): ObjectSchema
    {
        return $this->schema ?? $this->agent->getInputSchema();
    }

    /**
     * @param ToolCall|array<int, mixed> $toolCall
     */
    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        // Get the arguments from the given tool call.
        $arguments = $this->getArguments($toolCall);

        // Ensure arguments are valid as per the tool's schema.
        if ($arguments !== []) {
            $this->schema()->validate($arguments);
        }

        // Invoke the agent with the arguments.
        $result = $this->agent->invoke(input: $arguments);

        return $result->generation->parsedOutput ?? $result->text();
    }
}
