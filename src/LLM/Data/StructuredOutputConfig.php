<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Cortex\JsonSchema\Types\ObjectSchema;

class StructuredOutputConfig
{
    public function __construct(
        public readonly ObjectSchema $schema,
        public ?string $name = null,
        public ?string $description = null,
        public readonly bool $strict = true,
    ) {
        $this->name ??= $schema->getTitle() ?? 'schema_output';
        $this->description ??= $schema->getDescription();
    }
}
