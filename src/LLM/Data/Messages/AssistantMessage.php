<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Concerns\MessageHelpers;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;

readonly class AssistantMessage implements Message
{
    use MessageHelpers;

    public MessageRole $role;

    /**
     * @param string|\Cortex\LLM\Contracts\Content[]|null $content
     */
    public function __construct(
        public string|array|null $content = null,
        public ?ToolCallCollection $toolCalls = null,
        public ?string $name = null,
        public ?ResponseMetadata $metadata = null,
        public ?string $id = null,
    ) {
        $this->role = MessageRole::Assistant;
    }

    /**
     * @return string|\Cortex\LLM\Contracts\Content[]|null
     */
    public function content(): string|array|null
    {
        return $this->content;
    }

    public function text(): ?string
    {
        if (is_array($this->content)) {
            $texts = [];

            foreach ($this->content as $content) {
                if ($content instanceof TextContent) {
                    $texts[] = $content->text;
                }
            }

            return $texts !== []
                ? implode(PHP_EOL, $texts)
                : null;
        }

        return is_string($this->content)
            ? $this->content
            : null;
    }

    /**
     * Get the reasoning content of the message.
     */
    public function reasoning(): ?string
    {
        if (is_array($this->content)) {
            $reasonings = [];

            foreach ($this->content as $content) {
                if ($content instanceof ReasoningContent) {
                    $reasonings[] = $content->reasoning;
                }
            }

            return $reasonings !== []
                ? implode(PHP_EOL, $reasonings)
                : null;
        }

        return null;
    }

    public function isTextEmpty(): bool
    {
        return in_array($this->text(), [null, ''], true);
    }

    public function isReasoningEmpty(): bool
    {
        return in_array($this->reasoning(), [null, ''], true);
    }

    public function isToolInputEmpty(): bool
    {
        $toolCall = $this->toolCalls?->first();

        return in_array($toolCall->function->arguments ?? null, [null, ''], true);
    }

    /**
     * Determine if the message has tool calls.
     */
    public function hasToolCalls(): bool
    {
        return $this->toolCalls?->isNotEmpty() ?? false;
    }

    /**
     * Determine if the message has a tool call of the given name.
     */
    public function hasToolCall(string $name): bool
    {
        return $this->getToolCall($name) !== null;
    }

    /**
     * Get the tool call of the given name.
     */
    public function getToolCall(string $name): ?ToolCall
    {
        return $this->toolCalls?->first(fn(ToolCall $toolCall): bool => $toolCall->function->name === $name);
    }

    public function role(): MessageRole
    {
        return $this->role;
    }

    public function toArray(): array
    {
        $data = [
            'role' => $this->role->value,
            'content' => $this->content,
        ];

        if ($this->toolCalls !== null) {
            $data['tool_calls'] = $this->toolCalls->toArray();
        }

        if ($this->name !== null) {
            $data['name'] = $this->name;
        }

        if ($this->metadata !== null) {
            $data['metadata'] = $this->metadata->toArray();
        }

        return $data;
    }

    public function cloneWithContent(mixed $content): self
    {
        return new self($content, $this->toolCalls, $this->name, $this->metadata);
    }

    /**
     * Clone the message with new metadata.
     */
    public function cloneWithMetadata(ResponseMetadata $metadata): self
    {
        return new self($this->content, $this->toolCalls, $this->name, $metadata);
    }
}
