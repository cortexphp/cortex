<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class CitationsDelta
{
    /**
     * @param array<int, mixed> $citation
     */
    public function __construct(
        public array $citation,
    ) {}

    /**
     * @param array{citation: array<int, mixed>} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            citation: $payload['citation'],
        );
    }
}
