<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class ThinkingDelta
{
    public function __construct(
        public string $thinking,
    ) {}

    /**
     * @param array{thinking: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            thinking: $payload['thinking'],
        );
    }
}
