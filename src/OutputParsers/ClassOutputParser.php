<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Override;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\JsonSchema\Contracts\Schema;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;

class ClassOutputParser extends AbstractOutputParser
{
    protected Schema $schema;

    protected StructuredOutputParser $outputParser;

    /**
     * @param object|class-string $class
     */
    public function __construct(
        protected object|string $class,
        protected bool $strict = true,
    ) {
        $this->schema = SchemaFactory::fromClass($class, publicOnly: true);
        $this->outputParser = new StructuredOutputParser($this->schema, $strict);
    }

    public function parse(ChatGeneration|ChatGenerationChunk|string $output): object
    {
        $reflection = new ReflectionClass($this->class);

        try {
            $instance = $reflection->newInstanceWithoutConstructor();
        } catch (ReflectionException $e) {
            throw OutputParserException::failed('Failed to instantiate class: ' . $e->getMessage(), previous: $e);
        }

        foreach ($this->outputParser->parse($output) as $key => $value) {
            if (! $reflection->hasProperty($key)) {
                if (! $this->strict) {
                    continue;
                }

                throw OutputParserException::failed('Property ' . $key . ' does not exist on class');
            }

            $property = $reflection->getProperty($key);

            if (! $property->isPublic()) {
                throw OutputParserException::failed('Property ' . $key . ' is not public on class');
            }

            $propertyType = $property->getType();

            if ($propertyType instanceof ReflectionNamedType && enum_exists($propertyType->getName())) {
                /** @var class-string<\BackedEnum> $enumClass */
                $enumClass = $propertyType->getName();

                $value = $enumClass::from($value);
            }

            // TODO: coerce types?
            $instance->{$key} = $value;
        }

        return $instance;
    }

    #[Override]
    public function formatInstructions(): ?string
    {
        if ($this->formatInstructions !== null) {
            return $this->formatInstructions;
        }

        return $this->outputParser->formatInstructions();
    }
}
