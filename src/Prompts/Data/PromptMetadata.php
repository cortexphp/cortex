<?php

declare(strict_types=1);

namespace Cortex\Prompts\Data;

use Cortex\Facades\LLM;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\StructuredOutputConfig;
use Cortex\LLM\Contracts\LLM as LLMContract;

readonly class PromptMetadata
{
    /**
     * @param array<string, mixed> $parameters
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     * @param array<string, mixed> $additional
     */
    public function __construct(
        public LLMContract|string|null $provider = null,
        public ?string $model = null,
        public array $parameters = [],
        public array $tools = [],
        public StructuredOutputConfig|ObjectSchema|string|null $structuredOutput = null,
        public StructuredOutputMode $structuredOutputMode = StructuredOutputMode::Auto,
        public array $additional = [],
    ) {}

    public function llm(): LLMContract
    {
        $llm = $this->provider instanceof LLMContract
            ? $this->provider
            : LLM::provider($this->provider);

        if ($this->model !== null) {
            $llm->withModel($this->model);
        }

        if ($this->parameters !== []) {
            $llm->withParameters($this->parameters);
        }

        if ($this->tools !== []) {
            $llm->withTools($this->tools);
        }

        if ($this->structuredOutput !== null) {
            if ($this->structuredOutput instanceof StructuredOutputConfig) {
                $llm->withStructuredOutput(
                    $this->structuredOutput->schema,
                    $this->structuredOutput->name,
                    $this->structuredOutput->description,
                    $this->structuredOutput->strict,
                    $this->structuredOutputMode,
                );
            } else {
                $llm->withStructuredOutput(
                    output: $this->structuredOutput,
                    outputMode: $this->structuredOutputMode,
                );
            }
        }

        return $llm;
    }
}
