<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

use Cortex\LLM\Enums\MessageRole;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @extends Arrayable<string, mixed>
 */
interface Message extends Arrayable, Jsonable
{
    /**
     * Get the message content.
     *
     * @return array<int, Content>|string|null
     */
    public function content(): array|string|null;

    /**
     * Get the message text.
     */
    public function text(): ?string;

    /**
     * Get the message role.
     */
    public function role(): MessageRole;

    /**
     * Format the message.
     */
    public function format(): string;

    /**
     * Clone the message with a new content.
     */
    public function cloneWithContent(mixed $content): self;
}
