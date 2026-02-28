<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Data\Messages\Meta;

abstract class AbstractStreamEvent
{
    /**
     * @var array<string, mixed>
     */
    protected array $raw = [];

    protected ?Meta $meta = null;

    /**
     * @return array<string, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }

    public function meta(): ?Meta
    {
        return $this->meta;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function setRaw(array $payload): static
    {
        $this->raw = $payload;

        return $this;
    }

    public function setMeta(Meta $meta): static
    {
        $this->meta = $meta;

        return $this;
    }
}
