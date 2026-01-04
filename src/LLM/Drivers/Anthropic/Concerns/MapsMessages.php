<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use Cortex\Support\DataUrl;
use Cortex\LLM\Contracts\Message;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;

/** @mixin \Cortex\LLM\Drivers\Anthropic\AnthropicChat */
trait MapsMessages
{
    /**
     * Map the given messages to the Anthropic API format.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapMessagesForInput(MessageCollection $messages): array
    {
        return $messages
            ->map(fn (Message $message): array => $this->mapMessage($message))
            ->values()
            ->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapMessage(Message $message): array
    {
        return match (true) {
            $message instanceof ToolMessage => $this->mapToolMessage($message),
            $message instanceof AssistantMessage => $this->mapAssistantMessage($message),
            default => $this->mapGenericMessage($message),
        };
    }

    /**
     * Map a tool message (tool result) to Anthropic format.
     *
     * Tool results must be sent as a user message with tool_result content blocks.
     *
     * @return array<string, mixed>
     */
    private function mapToolMessage(ToolMessage $message): array
    {
        return [
            'role' => MessageRole::User->value,
            'content' => [
                [
                    'type' => 'tool_result',
                    'tool_use_id' => $message->id,
                    'content' => $message->text() ?? '',
                ],
            ],
        ];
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
                    'input' => $toolCall->function->arguments,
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
            array_map(fn (mixed $item): ?array => $this->mapContentBlock($item), $content),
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
     * Map image content to Anthropic's image format.
     *
     * @return array<string, mixed>
     */
    private function mapImageContent(ImageContent $content): array
    {
        $this->supportsFeatureOrFail(ModelFeature::Vision);

        if ($this->isDataUrl($content->url)) {
            $dataUrl = DataUrl::parse($content->url);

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

    private function isDataUrl(string $url): bool
    {
        return str_starts_with($url, 'data:');
    }
}

