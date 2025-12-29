<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

final class WebSearchToolResultContentBlock
{
    public string $type = 'web_search_tool_result';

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
