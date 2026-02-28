<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\ContentBlocks;

use Cortex\SDK\Anthropic\Contracts\ContentBlock;

final class ThinkingContentBlock implements ContentBlock
{
    public string $type = 'thinking';

    public function __construct(
        public string $thinking,
        public string $signature,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            thinking: $payload['thinking'] ?? '',
            signature: $payload['signature'] ?? '',
        );
    }
}
