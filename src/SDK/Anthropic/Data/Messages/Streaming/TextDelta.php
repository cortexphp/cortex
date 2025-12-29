<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class TextDelta
{
    public function __construct(
        public string $text,
    ) {}

    /**
     * @param array{text: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            text: $payload['text'],
        );
    }
}
