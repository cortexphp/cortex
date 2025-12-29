<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\ContentBlocks;

use Cortex\SDK\Anthropic\Contracts\ContentBlock;

final class RedactedThinkingContentBlock implements ContentBlock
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
