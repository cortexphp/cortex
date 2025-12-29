<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Contracts;

use Cortex\SDK\Anthropic\Data\Messages\Meta;

interface StreamEvent
{
    public static function from(array $payload): self;

    public function raw(): array;

    public function meta(): ?Meta;
}
