<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

class StreamBuffer
{
    /**
     * The buffer of items.
     *
     * @var array<array-key, mixed>
     */
    protected array $buffer = [];

    /**
     * Add an item to the buffer.
     */
    public function push(mixed $item): void
    {
        $this->buffer[] = $item;
    }

    /**
     * Prepend an item to the buffer.
     */
    public function prepend(mixed $item): void
    {
        array_unshift($this->buffer, $item);
    }

    /**
     * Return all items and clear the buffer.
     *
     * @return array<array-key, mixed>
     */
    public function drain(): array
    {
        $items = $this->buffer;
        $this->buffer = [];

        return $items;
    }

    /**
     * Check if the buffer is empty.
     */
    public function isEmpty(): bool
    {
        return $this->buffer === [];
    }

    /**
     * Check if the buffer is not empty.
     */
    public function isNotEmpty(): bool
    {
        return ! $this->isEmpty();
    }
}
