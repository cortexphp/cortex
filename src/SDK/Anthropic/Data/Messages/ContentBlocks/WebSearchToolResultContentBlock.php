<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\ContentBlocks;

use Cortex\SDK\Anthropic\Contracts\ContentBlock;

final class WebSearchToolResultContentBlock implements ContentBlock
{
    public string $type = 'web_search_tool_result';

    /**
     * @param array<int, mixed> $content
     */
    public function __construct(
        public string $toolUseId,
        public array $content,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            toolUseId: $payload['tool_use_id'],
            content: $payload['content'],
        );
    }
}
