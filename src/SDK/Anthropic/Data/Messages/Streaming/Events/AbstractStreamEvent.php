<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use Cortex\SDK\Anthropic\Data\Messages\Meta;

abstract class AbstractStreamEvent
{
    protected array $raw = [];

    protected ?Meta $meta = null;

    public function raw(): array
    {
        return $this->raw;
    }

    public function meta(): ?Meta
    {
        return $this->meta;
    }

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
