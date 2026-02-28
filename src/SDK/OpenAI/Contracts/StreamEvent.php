<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Contracts;

use Cortex\SDK\OpenAI\Data\Responses\Meta;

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
