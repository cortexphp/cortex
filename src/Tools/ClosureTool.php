<?php

declare(strict_types=1);

namespace Cortex\Tools;

use Closure;
use ReflectionFunction;
use ReflectionNamedType;
use Cortex\Attributes\Tool;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Support\DocParser;
use Cortex\JsonSchema\Types\ObjectSchema;

class ClosureTool extends AbstractTool
{
    protected ReflectionFunction $reflection;

    protected ObjectSchema $schema;

    public function __construct(
        protected Closure $closure,
        protected ?string $name = null,
        protected ?string $description = null,
    ) {
        $this->reflection = new ReflectionFunction($closure);
        $this->schema = Schema::fromClosure($closure, ignoreUnknownTypes: true);
    }

    public function name(): string
    {
        return $this->name ?? $this->resolveName();
    }

    public function description(): string
    {
        return $this->description ?? $this->resolveDescription();
    }

    public function schema(): ObjectSchema
    {
        return $this->schema;
    }

    /**
     * @param ToolCall|array<string, mixed> $toolCall
     */
    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        // Get the arguments from the given tool call.
        $arguments = $this->getArguments($toolCall);

        // Ensure arguments are valid as per the tool's schema.
        if ($arguments !== []) {
            $this->schema->validate($arguments);
        }

        // Add the context to the arguments if it is a parameter on the closure.
        foreach ($this->reflection->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && $type->getName() === RuntimeConfig::class) {
                $arguments[$parameter->getName()] = $config;
            }
        }

        // Invoke the closure with the arguments.
        return $this->reflection->invokeArgs($arguments);
    }

    /**
     * Attempt to resolve the name of the tool from the Tool attribute,
     * or the name of the closure if no Tool attribute is present.
     */
    protected function resolveName(string $default = 'closure'): string
    {
        $parameters = $this->getToolAttributeParameters();

        return $parameters['name'] ?? $default;
    }

    /**
     * Attempt to resolve the description of the tool from the Tool attribute,
     * or the docblock of the closure if no Tool attribute is present.
     */
    protected function resolveDescription(string $default = ''): string
    {
        $parameters = $this->getToolAttributeParameters();

        if (is_array($parameters)) {
            return $parameters['description'];
        }

        $docblock = $this->reflection->getDocComment();

        if ($docblock === false) {
            return $default;
        }

        $docParser = new DocParser($docblock);

        return $docParser->description() ?? $default;
    }

    /**
     * Get the parameters from the Tool attribute.
     *
     * @return array{name: string, description: string}|null
     */
    protected function getToolAttributeParameters(): ?array
    {
        $attributes = $this->reflection->getAttributes(Tool::class);

        if (isset($attributes[0])) {
            return $attributes[0]->getArguments();
        }

        return null;
    }
}
