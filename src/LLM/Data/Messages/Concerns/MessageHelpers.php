<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Messages\Concerns;

/**
 * @mixin \Cortex\LLM\Contracts\Message
 */
trait MessageHelpers
{
    /**
     * Format the message as a string.
     */
    public function format(): string
    {
        return sprintf('%s: %s', ucfirst((string) $this->role()->value), $this->text());
    }

    /**
     * Convert the message to a JSON string.
     *
     * @throws \JsonException
     */
    public function toJson($options = 0): string
    {
        return json_encode($this->toArray(), $options | JSON_THROW_ON_ERROR);
    }

    public function __toString(): string
    {
        return $this->format();
    }
}
