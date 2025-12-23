<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class InputJsonDelta
{
    public function __construct(
        public string $type,
        public string $partialJson,
    ) {}

    /**
     * @param array{type: string, partial_json: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            type: $payload['type'],
            partialJson: $payload['partial_json'],
        );
    }
}
