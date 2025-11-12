<?php

declare(strict_types=1);

namespace Cortex\Tools;

use Closure;
use Cortex\LLM\Data\ToolCall;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Contracts\Tool;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Exceptions\PipelineException;
use Cortex\LLM\Data\Messages\ToolMessage;

abstract class AbstractTool implements Tool, Pipeable
{
    use CanPipe;

    /**
     * @return array<string, mixed>
     */
    public function format(): array
    {
        $output = [
            'name' => $this->name(),
            'description' => $this->description(),
        ];

        $schema = $this->schema();

        // If the schema has no properties, then we don't need to include the parameters.
        if ($schema->getPropertyKeys() !== []) {
            $output['parameters'] = $schema->toArray(includeSchemaRef: false, includeTitle: false);
        }

        return $output;
    }

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        if (! is_array($payload)) {
            throw new PipelineException('Input must be an array.');
        }

        return $next($this->invoke($payload, $config), $config);
    }

    /**
     * Get the arguments from the tool call instance or array.
     *
     * @param ToolCall|array<string, mixed> $toolCall
     *
     * @return array<string, mixed>
     */
    public function getArguments(ToolCall|array $toolCall): array
    {
        return is_array($toolCall)
            ? $toolCall
            : $toolCall->function->arguments;
    }

    public function invokeAsToolMessage(ToolCall $toolCall, ?RuntimeConfig $config = null): ToolMessage
    {
        $result = $this->invoke($toolCall, $config);

        if (is_array($result)) {
            $result = json_encode($result);
        }

        return new ToolMessage(
            (string) $result,
            $toolCall->id,
            $this->name(),
        );
    }
}
