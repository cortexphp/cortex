<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class InputJsonDelta
{
    public function __construct(
        public string $partialJson,
    ) {}

    /**
     * @param array{partial_json: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            partialJson: $payload['partial_json'],
        );
    }
}
