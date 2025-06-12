<?php

declare(strict_types=1);

namespace Cortex\Tasks;

use Override;
use Cortex\Tools\SchemaTool;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\Contracts\OutputParser;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Tasks\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\OutputParsers\JsonOutputToolsParser;

class StructuredOutputTask extends AbstractTask
{
    /**
     * @param MessageCollection|array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $initialPromptVariables
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     */
    public function __construct(
        protected string $name,
        protected ObjectSchema $schema,
        protected LLM $llm,
        protected MessageCollection|array $messages,
        protected ?string $description = null,
        protected ?OutputParser $outputParser = null,
        protected array $initialPromptVariables = [],
        protected StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
        protected array $tools = [],
        protected ToolChoice|string $toolChoice = ToolChoice::Auto,
        public bool $strict = true,
        protected int $maxIterations = 1,
    ) {
        parent::__construct($initialPromptVariables);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    #[Override]
    public function messages(): MessageCollection
    {
        $messages = is_array($this->messages)
            ? new MessageCollection($this->messages)
            : $this->messages;

        $supportsStructuredOutput = $this->llm()->supportsFeature(ModelFeature::StructuredOutput);
        $formatInstructions = $this->outputParser()?->formatInstructions();

        if ($formatInstructions !== null) {
            // Add format instructions to the system message if the LLM does not support structured output.
            if (! $messages->hasMessageByRole(MessageRole::System) && ! $supportsStructuredOutput) {
                $messages->prepend(new SystemMessage($formatInstructions));
            } else {
                $messages = $messages->map(function (Message $message) use ($supportsStructuredOutput, $formatInstructions): Message {
                    if ($message->role() === MessageRole::System && ! $supportsStructuredOutput) {
                        return $message->cloneWithContent($message->text() . "\n\n" . $formatInstructions);
                    }

                    return $message;
                });
            }
        }

        /** @var MessageCollection $messages */
        return $messages;
    }

    public function schema(): ObjectSchema
    {
        return $this->schema;
    }

    #[Override]
    public function llm(): LLM
    {
        $schema = $this->schema();
        $name = $this->name();
        $description = $this->description();
        $llm = $this->llm;

        if ($this->tools !== []) {
            $llm = $llm->withTools($this->tools, $this->toolChoice);
        }

        if ($this->outputMode === StructuredOutputMode::Auto) {
            $llm = match (true) {
                $this->llm->supportsFeature(ModelFeature::StructuredOutput) => $this->llm->withStructuredOutputConfig(
                    $schema,
                    $name,
                    $description,
                ),
                $this->llm->supportsFeature(ModelFeature::JsonOutput) => $this->llm->forceJsonOutput(),
                default => $this->llm,
            };
        }

        if ($this->outputMode === StructuredOutputMode::Json && $this->llm->supportsFeature(ModelFeature::JsonOutput)) {
            $llm = $llm->forceJsonOutput();
        }

        if ($this->outputMode === StructuredOutputMode::Tool && $this->llm->supportsFeature(ModelFeature::ToolCalling)) {
            $this->outputParser = new JsonOutputToolsParser(key: $name, singleToolCall: true);

            // TODO: pipe a schema validator to the pipeline for the tool arguments
            $llm = $llm->addTool(new SchemaTool($schema, $name, $description));
        }

        return $llm;
    }

    /**
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>
     */
    public function tools(): array
    {
        return $this->tools;
    }

    #[Override]
    public function outputParser(): ?OutputParser
    {
        return $this->outputParser;
    }
}
