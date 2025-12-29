<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class CitationsDelta
{
    public function __construct(
        public array $citation,
    ) {}

    /**
     * @param array{citations: array} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            citation: $payload['citation'],
        );
    }
}
