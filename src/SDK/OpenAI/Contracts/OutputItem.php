<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Contracts;

interface OutputItem
{
    public string $type { get; }

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self;
}
