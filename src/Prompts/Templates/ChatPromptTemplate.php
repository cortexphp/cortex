<?php

declare(strict_types=1);

namespace Cortex\Prompts\Templates;

use Override;
use Cortex\Support\Utils;
use Cortex\LLM\Contracts\Message;
use Illuminate\Support\Collection;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\Exceptions\PromptException;
use Cortex\JsonSchema\Enums\SchemaType;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\JsonSchema\Types\UnionSchema;
use Cortex\JsonSchema\Types\ObjectSchema;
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

        if ($this->messages->isEmpty()) {
            throw new PromptException('Messages cannot be empty.');
        }
    }

    public function format(?array $variables = null): MessageCollection
    {
        $variables = array_merge($this->initialVariables, $variables ?? []);

        if ($this->strict && $variables !== []) {
            $inputSchema = $this->inputSchema ?? $this->defaultInputSchema();
            $inputSchema->validate($variables);
        }

        // Replace any placeholders with the actual messages and variables with the actual values
        return $this->messages->replacePlaceholders($variables)->replaceVariables($variables);
    }

    public function variables(): Collection
    {
        return $this->messages->variables()
            ->merge(array_keys($this->initialVariables))
            ->unique();
    }

    public function addMessage(Message|MessagePlaceholder $message): self
    {
        $this->messages->add($message);

        return $this;
    }

    #[Override]
    public function defaultInputSchema(): ObjectSchema
    {
        $properties = $this->variables()
            // Remove message placeholder variables
            ->diff($this->messages->placeholderVariables())
            ->map(fn(string $variable): UnionSchema => SchemaFactory::union([
                SchemaType::String,
                SchemaType::Number,
                SchemaType::Boolean,
                SchemaType::Integer,
            ], $variable)->required())
            ->values()
            ->toArray();

        return SchemaFactory::object()
            ->properties(...$properties);
    }
}
