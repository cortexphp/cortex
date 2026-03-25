<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel\Concerns;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\AudioContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;

/**
 * Serializes Cortex message objects into the OTel gen_ai input/output messages JSON schema.
 *
 * @see https://opentelemetry.io/docs/specs/semconv/gen-ai/gen-ai-input-messages.json
 */
trait SerializesMessages
{
    private function serializeMessages(MessageCollection $messages): string
    {
        $serialized = $messages->withoutPlaceholders()->map(
            fn(Message $message): array => $this->serializeMessage($message),
        )->values()->all();

        return (string) json_encode($serialized);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(Message $message): array
    {
        $result = [
            'role' => $message->role()->value,
            'parts' => $this->serializeContentToParts($message),
        ];

        if (property_exists($message, 'name') && $message->name !== null) {
            $result['name'] = $message->name;
        }

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeContentToParts(Message $message): array
    {
        $content = $message->content();

        // Tool messages are always a single tool_call_response part
        if (property_exists($message, 'id') && $message->role()->value === 'tool') {
            return [[
                'type' => 'tool_call_response',
                'id' => $message->id,
                'response' => is_string($content) ? $content : (string) json_encode($content),
            ]];
        }

        $parts = [];

        if (is_string($content) && $content !== '') {
            $parts[] = [
                'type' => 'text',
                'content' => $content,
            ];
        } elseif (is_array($content)) {
            foreach ($content as $item) {
                $part = match (true) {
                    $item instanceof TextContent => $item->text !== null
                        ? [
                            'type' => 'text',
                            'content' => $item->text,
                        ]
                        : null,
                    $item instanceof ReasoningContent => [
                        'type' => 'reasoning',
                        'content' => $item->reasoning,
                    ],
                    $item instanceof ImageContent => $this->serializeImagePart($item),
                    $item instanceof AudioContent => [
                        'type' => 'blob',
                        'modality' => 'audio',
                        'mime_type' => 'audio/' . $item->format,
                        'content' => $item->base64Data,
                    ],
                    default => null,
                };

                if ($part !== null) {
                    $parts[] = $part;
                }
            }
        }

        // Tool call requests live on assistant messages alongside any text content
        if (property_exists($message, 'toolCalls') && $message->toolCalls !== null) {
            foreach ($message->toolCalls as $toolCall) {
                /** @var ToolCall $toolCall */
                $parts[] = [
                    'type' => 'tool_call',
                    'id' => $toolCall->id,
                    'name' => $toolCall->function->name,
                    'arguments' => $toolCall->function->arguments,
                ];
            }
        }

        return $parts;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeImagePart(ImageContent $image): array
    {
        $url = $image->url;

        if (str_starts_with($url, 'data:')) {
            return [
                'type' => 'blob',
                'modality' => 'image',
                'mime_type' => $image->mimeType ?? 'image/jpeg',
                'content' => (string) preg_replace('/^data:[^;]+;base64,/', '', $url),
            ];
        }

        return [
            'type' => 'uri',
            'modality' => 'image',
            'mime_type' => $image->mimeType,
            'uri' => $url,
        ];
    }
}
