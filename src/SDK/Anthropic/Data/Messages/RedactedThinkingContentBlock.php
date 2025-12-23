<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

final class RedactedThinkingContentBlock
{
    public string $type = 'redacted_thinking';

    public function __construct(
        public string $text,
        public string $data,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            text: $payload['text'],
            data: $payload['data'],
        );
    }
}
