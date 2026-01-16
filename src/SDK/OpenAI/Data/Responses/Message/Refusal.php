<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Message;

final class Refusal
{
    public string $type = 'refusal';

    public function __construct(
        public string $reason,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            reason: $payload['reason'],
        );
    }
}
