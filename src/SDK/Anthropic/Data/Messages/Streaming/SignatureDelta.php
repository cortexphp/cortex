<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class SignatureDelta
{
    public function __construct(
        public string $type,
        public string $signature,
    ) {}

    /**
     * @param array{type: string, signature: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            type: $payload['type'],
            signature: $payload['signature'],
        );
    }
}
