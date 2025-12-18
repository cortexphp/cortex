<?php

declare(strict_types=1);

namespace Cortex\Tools;

use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Exceptions\GenericException;
use Cortex\JsonSchema\Types\ObjectSchema;

class SchemaTool extends AbstractTool
{
    public const string NAME = 'schema_output';

    public function __construct(
        protected ObjectSchema $schema,
        protected ?string $description = null,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return $this->description
            ?? $this->schema->getDescription()
            ?? '';
    }

    public function schema(): ObjectSchema
    {
        return $this->schema;
    }

    /**
     * @param ToolCall|array<int, mixed> $toolCall
     */
    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        throw new GenericException(
            'The Schema tool does not support invocation. It is only used for structured output.',
        );
    }
}
