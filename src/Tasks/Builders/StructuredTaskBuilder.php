<?php

declare(strict_types=1);

namespace Cortex\Tasks\Builders;

use BackedEnum;
use ReflectionEnum;
use Cortex\Facades\LLM;
use InvalidArgumentException;
use Cortex\Contracts\Pipeable;
use Cortex\Tasks\Contracts\Task;
use Cortex\Contracts\OutputParser;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\Tasks\StructuredOutputTask;
use Cortex\JsonSchema\Contracts\Schema;
use Cortex\Tasks\Contracts\TaskBuilder;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\OutputParsers\EnumOutputParser;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\OutputParsers\ClassOutputParser;
use Cortex\Tasks\Enums\StructuredOutputMode;
use Cortex\Tasks\Builders\Concerns\BuildsTasks;
use Cortex\OutputParsers\StructuredOutputParser;

class StructuredTaskBuilder implements TaskBuilder, Pipeable
{
    use BuildsTasks;

    protected ?ObjectSchema $schema = null;

    protected StructuredOutputMode $outputMode = StructuredOutputMode::Auto;

    protected bool $strict = true;

    /**
     * Specify the schema that the LLM should output.
     */
    public function schema(ObjectSchema $schema): self
    {
        $this->schema = $schema;

        return $this;
    }

    /**
     * Specify the schema, class or enum that the LLM should output.
     *
     * @param class-string|\Cortex\JsonSchema\Types\ObjectSchema $outputType
     */
    public function output(ObjectSchema|string $outputType): self
    {
        if (is_string($outputType)) {
            return match (true) {
                enum_exists($outputType) && is_subclass_of($outputType, BackedEnum::class) => $this->enum($outputType),
                class_exists($outputType) => $this->class($outputType),
                default => throw new InvalidArgumentException('Unsupported output type: ' . $outputType),
            };
        }

        return $this->schema($outputType);
    }

    /**
     * Determine how the structured output should be handled by the LLM.
     */
    public function outputMode(StructuredOutputMode $outputMode): self
    {
        $this->outputMode = $outputMode;

        return $this;
    }

    /**
     * Convenience method to define required properties for an object schema.
     * All properties will be set as required and no additional properties will be allowed.
     */
    public function properties(Schema ...$properties): self
    {
        // Ensure all properties are required.
        $properties = array_map(
            fn(Schema $property): Schema => $property->required(),
            $properties,
        );

        return $this->schema(
            SchemaFactory::object()->properties(...$properties),
        );
    }

    /**
     * Specify the enum that the LLM should output.
     *
     * @param class-string<\BackedEnum> $enum
     */
    public function enum(string $enum): self
    {
        if (! enum_exists($enum)) {
            throw new InvalidArgumentException(sprintf('Enum %s does not exist', $enum));
        }

        $reflection = new ReflectionEnum($enum);

        $objectSchema = SchemaFactory::object();
        $values = array_column($enum::cases(), 'value');

        $schema = match ($reflection->getBackingType()?->getName()) {
            'string' => $objectSchema->properties(
                SchemaFactory::string(class_basename($enum))->enum($values),
            ),
            'int' => $objectSchema->properties(
                SchemaFactory::integer(class_basename($enum))->enum($values),
            ),
            default => throw new InvalidArgumentException('Unsupported enum backing type. "int" or "string" are supported.'),
        };

        $this->outputParser = new EnumOutputParser($enum);

        return $this->schema($schema);
    }

    /**
     * Specify the class that the LLM should output.
     */
    public function class(string $class): self
    {
        $this->outputParser = new ClassOutputParser($class);

        return $this->schema(SchemaFactory::fromClass($class));
    }

    /**
     * Whether to throw an exception if the LLM does not output a valid response.
     */
    public function strict(bool $strict = true): self
    {
        $this->strict = $strict;

        return $this;
    }

    public function build(): Task
    {
        if ($this->schema === null) {
            throw new InvalidArgumentException('Task schema is required');
        }

        if ($this->name === null) {
            throw new InvalidArgumentException('Task name is required');
        }

        // if ($this->prompt === null) {
        //     throw new InvalidArgumentException('Task prompt is required');
        // }

        if ($this->messages === []) {
            if ($this->userMessage === null) {
                throw new InvalidArgumentException('Task user message is required');
            }

            $messages = [];

            if ($this->system !== null) {
                $messages[] = new SystemMessage($this->system);
            }

            $messages[] = new UserMessage($this->userMessage);

            $this->messages = $messages;
        }

        return new StructuredOutputTask(
            name: $this->name,
            schema: $this->schema,
            llm: $this->llm ?? LLM::provider(),
            messages: $this->messages,
            description: $this->description,
            outputParser: $this->getOutputParser(),
            initialPromptVariables: $this->initialPromptVariables,
            outputMode: $this->outputMode,
            tools: $this->tools,
            toolChoice: $this->toolChoice,
            strict: $this->strict,
            maxIterations: $this->maxIterations,
        );
    }

    protected function defaultOutputParser(): OutputParser
    {
        return new StructuredOutputParser($this->schema, $this->strict);
    }
}
