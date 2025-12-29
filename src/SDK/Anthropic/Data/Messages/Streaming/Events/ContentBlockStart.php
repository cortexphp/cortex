<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use InvalidArgumentException;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\TextContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ServerToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\RedactedThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\WebSearchToolResultContentBlock;

final class ContentBlockStart extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param int $index The index of the content block in the final message.
     */
    public function __construct(
        public int $index,
        public TextContentBlock|ThinkingContentBlock|RedactedThinkingContentBlock|ToolUseContentBlock|ServerToolUseContentBlock|WebSearchToolResultContentBlock $contentBlock,
    ) {}

    public static function from(array $payload): self
    {
        // dump($payload);
        $contentBlock = match ($payload['content_block']['type']) {
            'text' => TextContentBlock::from($payload['content_block']),
            'thinking' => ThinkingContentBlock::from($payload['content_block']),
            'redacted_thinking' => RedactedThinkingContentBlock::from($payload['content_block']),
            'tool_use' => ToolUseContentBlock::from($payload['content_block']),
            'server_tool_use' => ServerToolUseContentBlock::from($payload['content_block']),
            'web_search_tool_result' => WebSearchToolResultContentBlock::from($payload['content_block']),
            default => throw new InvalidArgumentException('Invalid content type: ' . $payload['content_block']['type']),
        };

        return new self(
            index: $payload['index'],
            contentBlock: $contentBlock,
        )->setRaw($payload);
    }
}
