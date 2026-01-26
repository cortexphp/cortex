<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use ArrayObject;
use Cortex\Support\Utils;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;

/** @mixin \Cortex\LLM\Drivers\Anthropic\AnthropicChat */
trait MapsMessages
{
    /**
     * Map the given messages to the Anthropic API format.
     *
     * Anthropic requires consecutive tool results to be merged into a single
     * user message, as it doesn't allow consecutive messages with the same role.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapMessagesForInput(MessageCollection $messages): array
    {
        $mapped = [];
        $pendingToolResults = [];

        foreach ($messages as $message) {
            if ($message instanceof ToolMessage) {
                $pendingToolResults[] = $this->mapToolResultBlock($message);

                continue;
            }

            // Flush any pending tool results before adding the next message
            if ($pendingToolResults !== []) {
                $mapped[] = $this->createToolResultsMessage($pendingToolResults);
                $pendingToolResults = [];
            }

            $mapped[] = $this->mapMessage($message);
        }

        // Flush any remaining tool results at the end
        if ($pendingToolResults !== []) {
            $mapped[] = $this->createToolResultsMessage($pendingToolResults);
        }

        return $mapped;
    }

    /**
     * Create a single user message containing all tool results.
     *
     * @param array<int, array<string, mixed>> $toolResults
     *
     * @return array<string, mixed>
     */
    private function createToolResultsMessage(array $toolResults): array
    {
        return [
            'role' => MessageRole::User->value,
            'content' => $toolResults,
        ];
    }

    /**
     * Map a tool message to a tool_result content block.
     *
     * @return array<string, mixed>
     */
    private function mapToolResultBlock(ToolMessage $message): array
    {
        return [
            'type' => 'tool_result',
            'tool_use_id' => $message->id,
            'content' => $message->text() ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapMessage(Message $message): array
    {
        return match (true) {
            $message instanceof AssistantMessage => $this->mapAssistantMessage($message),
            default => $this->mapGenericMessage($message),
        };
    }

    /**
     * Map an assistant message to Anthropic format.
     *
     * Tool calls are represented as tool_use content blocks in Anthropic.
     *
     * @return array<string, mixed>
     */
    private function mapAssistantMessage(AssistantMessage $message): array
    {
        $content = $this->mapMessageContent($message->content);

        if ($message->toolCalls?->isNotEmpty()) {
            foreach ($message->toolCalls as $toolCall) {
                $content[] = [
                    'type' => 'tool_use',
                    'id' => $toolCall->id,
                    'name' => $toolCall->function->name,
                    'input' => new ArrayObject($toolCall->function->arguments),
                ];
            }
        }

        return [
            'role' => MessageRole::Assistant->value,
            'content' => $content,
        ];
    }

    /**
     * Map a generic message (user, etc.) to Anthropic format.
     *
     * @return array<string, mixed>
     */
    private function mapGenericMessage(Message $message): array
    {
        $formattedMessage = $message->toArray();

        if (isset($formattedMessage['content']) && is_array($formattedMessage['content'])) {
            $formattedMessage['content'] = $this->mapMessageContent($formattedMessage['content']);
        }

        // Anthropic does not support message IDs, so we remove it.
        unset($formattedMessage['id']);

        return $formattedMessage;
    }

    /**
     * Map message content to Anthropic content blocks.
     *
     * @param string|array<int, mixed>|null $content
     *
     * @return array<int, array<string, mixed>>
     */
    private function mapMessageContent(string|array|null $content): array
    {
        if ($content === null) {
            return [];
        }

        if (is_string($content)) {
            return [
                [
                    'type' => 'text',
                    'text' => $content,
                ],
            ];
        }

        return array_values(array_filter(
            array_map(fn(mixed $item): ?array => $this->mapContentBlock($item), $content),
        ));
    }

    /**
     * Map a single content block to Anthropic format.
     *
     * @return array<string, mixed>|null
     */
    private function mapContentBlock(mixed $content): ?array
    {
        return match (true) {
            $content instanceof TextContent => $this->mapTextContent($content),
            $content instanceof ImageContent => $this->mapImageContent($content),
            $content instanceof ReasoningContent => $this->mapReasoningContent($content),
            is_array($content) => $content,
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    private function mapTextContent(TextContent $content): array
    {
        return [
            'type' => 'text',
            'text' => $content->text,
        ];
    }

    /**
     * Map reasoning content back to Anthropic's thinking block format.
     *
     * According to Anthropic's documentation, thinking blocks must be passed
     * back unmodified in multi-turn conversations to maintain reasoning flow.
     *
     * @return array<string, mixed>
     */
    private function mapReasoningContent(ReasoningContent $content): array
    {
        // Check if this is a redacted_thinking block
        if (isset($content->metadata['type']) && $content->metadata['type'] === 'redacted_thinking') {
            return [
                'type' => 'redacted_thinking',
                'data' => $content->reasoning,
            ];
        }

        // Default to thinking block
        $block = [
            'type' => 'thinking',
            'thinking' => $content->reasoning,
        ];

        // Include signature if it exists in metadata
        if (isset($content->metadata['signature'])) {
            $block['signature'] = $content->metadata['signature'];
        }

        return $block;
    }

    /**
     * Map image content to Anthropic's image format.
     *
     * @return array<string, mixed>
     */
    private function mapImageContent(ImageContent $content): array
    {
        $this->supportsFeatureOrFail(ModelFeature::Vision);

        if (Utils::isDataUrl($content->url)) {
            $dataUrl = $content->toDataUrl();

            return [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $dataUrl->mediaType,
                    'data' => $dataUrl->data,
                ],
            ];
        }

        return [
            'type' => 'image',
            'source' => [
                'type' => 'url',
                'url' => $content->url,
            ],
        ];
    }
}
