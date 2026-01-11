<?php

declare(strict_types=1);

namespace Cortex\Tools;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Exceptions\GenericException;
use Cortex\JsonSchema\Types\ObjectSchema;

class FrontendTool extends AbstractTool
{
    /**
     * @param array<string, mixed> $schema
     */
    public function __construct(
        protected string $name,
        protected ?string $description = null,
        protected array $schema = [],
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
        $schema = Schema::from($this->schema);

        if (! $schema instanceof ObjectSchema) {
            throw new GenericException(sprintf('Schema for tool [%s] is not an object', $this->name));
        }

        return $schema;
    }

    /**
     * @param ToolCall|array<int, mixed> $toolCall
     */
    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        throw new GenericException(
            'The Frontend tool does not support invocation. It is only used for frontend output.',
        );
    }
}
