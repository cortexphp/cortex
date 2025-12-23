<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Contracts;

interface StreamEvent
{
    public string $type { get; }

    public static function from(array $payload): self;

    public function raw(): array;

    public function headers(): array;
}
