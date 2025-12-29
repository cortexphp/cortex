<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Contracts;

interface ContentBlock
{
    public string $type { get; }

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self;
}
