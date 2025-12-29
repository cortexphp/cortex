<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming;

final class SignatureDelta
{
    public function __construct(
        public string $signature,
    ) {}

    /**
     * @param array{signature: string} $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            signature: $payload['signature'],
        );
    }
}
