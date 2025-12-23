<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use InvalidArgumentException;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\TextContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\RedactedThinkingContentBlock;

final class ContentBlockStart extends AbstractStreamEvent implements StreamEvent
{
    public string $type = 'content_block_start';

    /**
     * @param int $index The index of the content block in the final message.
     */
    public function __construct(
        public int $index,
        public TextContentBlock|ThinkingContentBlock|RedactedThinkingContentBlock|ToolUseContentBlock $contentBlock,
    ) {}

    public static function from(array $payload): self
    {
        $contentBlock = match ($payload['content_block']['type']) {
            'text' => TextContentBlock::from($payload['content_block']),
            'thinking' => ThinkingContentBlock::from($payload['content_block']),
            'redacted_thinking' => RedactedThinkingContentBlock::from($payload['content_block']),
            'tool_use' => ToolUseContentBlock::from($payload['content_block']),
            default => throw new InvalidArgumentException('Invalid content type: ' . $payload['content_block']['type']),
        };

        $instance = new self(
            index: $payload['index'],
            contentBlock: $contentBlock,
        );

        return $instance->setRaw($payload);
    }
}
