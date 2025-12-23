<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class TextDelta
{
    public function __construct(
        public string $type,
        public string $text,
    ) {}

    /**
     * @param array{type: string, text: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            type: $payload['type'],
            text: $payload['text'],
        );
    }
}
