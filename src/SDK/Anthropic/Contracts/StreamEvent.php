<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Contracts;

use Cortex\SDK\Anthropic\Data\Messages\Meta;

interface StreamEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self;

    /**
     * @return array<string, mixed>
     */
    public function raw(): array;

    public function meta(): ?Meta;
}
