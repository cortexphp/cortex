<?php

declare(strict_types=1);

namespace Cortex\Prompts\Builders;

use Cortex\Contracts\Pipeable;
use Cortex\Prompts\Contracts\PromptBuilder;
use Cortex\Agents\Prebuilt\GenericAgentBuilder;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Prompts\Builders\Concerns\BuildsPrompts;

class ChatPromptBuilder implements PromptBuilder
{
    use BuildsPrompts;

    /**
     * @var \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string
     */
    protected MessageCollection|array|string $messages = [];

    public function build(): ChatPromptTemplate&Pipeable
    {
        return new ChatPromptTemplate(
            $this->messages,
            $this->initialVariables,
            $this->metadata,
            $this->inputSchema,
            $this->strict,
        );
    }

    /**
     * @param \Cortex\LLM\Data\Messages\MessageCollection|non-empty-array<int, \Cortex\LLM\Contracts\Message|\Cortex\LLM\Data\Messages\MessagePlaceholder>|string $messages
     */
    public function messages(MessageCollection|array|string $messages): self
    {
        $this->messages = $messages;

        return $this;
    }

    /**
     * Convenience method to build a generic agent builder from the chat prompt builder.
     */
    public function agentBuilder(): GenericAgentBuilder
    {
        return new GenericAgentBuilder()->withPrompt($this);
    }

    /**
     * Convenience method to build and then format the prompt.
     *
     * @param array<string, mixed>|null $variables
     */
    public function format(?array $variables = null): MessageCollection
    {
        return $this->build()->format($variables);
    }
}
