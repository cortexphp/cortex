<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages;

use Cortex\LLM\Contracts\Content;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Concerns\MessageHelpers;

readonly class UserMessage implements Message
{
    use MessageHelpers;

    public MessageRole $role;

    /**
     * @param string|\Cortex\LLM\Contracts\Content[] $content
     */
    public function __construct(
        public string|array $content,
        public ?string $id = null,
        public ?string $name = null,
    ) {
        $this->role = MessageRole::User;
    }

    /**
     * @return string|\Cortex\LLM\Contracts\Content[]
     */
    public function content(): string|array
    {
        return $this->content;
    }

    public function text(): ?string
    {
        if (is_array($this->content)) {
            foreach ($this->content as $content) {
                if ($content instanceof TextContent) {
                    return $content->text;
                }
            }
        }

        return is_string($this->content)
            ? $this->content
            : null;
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

        if ($this->id !== null) {
            $data['id'] = $this->id;
        }

        if ($this->name !== null) {
            $data['name'] = $this->name;
        }

        return $data;
    }

    public function cloneWithContent(mixed $content): self
    {
        return new self($content, $this->id, $this->name);
    }

    /**
     * Attach additional content to the message.
     */
    public function attach(Content ...$content): self
    {
        $newContent = [];

        if (is_string($this->content)) {
            $newContent[] = new TextContent($this->content);
        }

        return $this->cloneWithContent([...$newContent, ...$content]);
    }
}
