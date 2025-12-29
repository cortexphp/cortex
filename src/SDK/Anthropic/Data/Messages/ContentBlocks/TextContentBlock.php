<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\ContentBlocks;

use Cortex\SDK\Anthropic\Contracts\ContentBlock;

final class TextContentBlock implements ContentBlock
{
    public string $type = 'text';

    public function __construct(
        public string $text,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            text: $payload['text'],
        );
    }
}
