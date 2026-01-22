<?php

declare(strict_types=1);

namespace Cortex\Prompts\Templates;

use Override;
use Cortex\Support\Utils;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\Message;
use Illuminate\Support\Collection;
use Cortex\Exceptions\PromptException;
use Cortex\JsonSchema\Enums\SchemaType;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\UnionSchema;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;

class ChatPromptTemplate extends AbstractPromptTemplate
{
    public MessageCollection $messages;

    /**
     * @param MessageCollection|array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string $messages
     * @param array<string, mixed> $initialVariables
     */
    public function __construct(
        MessageCollection|array|string $messages,
        public array $initialVariables = [],
        public ?PromptMetadata $metadata = null,
        public ?ObjectSchema $inputSchema = null,
        public bool $strict = true,
    ) {
        $this->messages = Utils::toMessageCollection($messages);
        $this->inputSchema ??= $this->defaultInputSchema();
    }

    public function format(?array $variables = null): MessageCollection
    {
        if ($this->messages->isEmpty()) {
            throw new PromptException('Messages cannot be empty.');
        }

        $variables = array_merge($this->initialVariables, $variables ?? []);

        if ($this->strict && $variables !== []) {
            $this->inputSchema->validate($variables);
        }

        // Replace any placeholders with the actual messages and variables with the actual values
        return $this->messages->replacePlaceholders($variables)
            ->replaceVariables($variables, $this->getCompiler());
    }

    public function variables(): Collection
    {
        return $this->messages->variables($this->getCompiler())
            ->merge(array_keys($this->initialVariables))
            ->unique();
    }

    /**
     * Add a message to the prompt template.
     */
    public function addMessage(Message|MessagePlaceholder $message): self
    {
        $this->messages->add($message);

        return $this;
    }

    /**
     * Keep only the message placeholders in the prompt template and remove all other messages.
     */
    public function keepOnlyPlaceholders(): self
    {
        $this->messages = $this->messages->onlyPlaceholders();

        return $this;
    }

    #[Override]
    public function defaultInputSchema(): ObjectSchema
    {
        $properties = $this->variables()
            // Remove message placeholder variables
            ->diff($this->messages->placeholderVariables())
            ->map(fn(string $variable): UnionSchema => Schema::union([
                SchemaType::String,
                SchemaType::Number,
                SchemaType::Boolean,
                SchemaType::Integer,
            ], $variable)->required())
            ->values()
            ->toArray();

        return Schema::object()
            ->properties(...$properties);
    }

    public function getInputSchema(): ObjectSchema
    {
        return $this->inputSchema ?? $this->defaultInputSchema();
    }

    /**
     * Convenience method to build a generic agent builder from the prompt template.
     */
    public function agentBuilder(): GenericAgentBuilder
    {
        return new GenericAgentBuilder()->withPrompt($this);
    }
}
