<?php

declare(strict_types=1);

namespace Cortex\Prompts\Data;

use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\Tasks\Enums\StructuredOutputMode;

readonly class PromptMetadata
{
    /**
     * @param array<string, mixed> $parameters
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     * @param array<string, mixed> $additional
     */
    public function __construct(
        public ?string $provider = null,
        public ?string $model = null,
        public array $parameters = [],
        public array $tools = [],
        public StructuredOutputConfig|ObjectSchema|string|null $structuredOutput = null,
        public StructuredOutputMode $structuredOutputMode = StructuredOutputMode::Auto,
        public array $additional = [],
    ) {}
}
