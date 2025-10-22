<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Contracts\Message;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\FileContent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\AudioContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsMessages
{
    /**
     * Take the given messages and format them for the OpenAI Responses API.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapMessagesForInput(MessageCollection $messages): array
    {
        return $messages
            ->map(function (Message $message): array {
                // Handle ToolMessage specifically for Responses API
                if ($message instanceof ToolMessage) {
                    return [
                        'role' => $message->role->value,
                        'content' => $this->mapContentForResponsesAPI($message->content()),
                        'tool_call_id' => $message->id,
                    ];
                }

                // Handle AssistantMessage with tool calls
                if ($message instanceof AssistantMessage && $message->toolCalls?->isNotEmpty()) {
                    $baseMessage = [
                        'role' => $message->role->value,
                    ];

                    // Add content if present
                    if ($message->content() !== null) {
                        $baseMessage['content'] = $this->mapContentForResponsesAPI($message->content());
                    }

                    // Add tool calls
                    $baseMessage['tool_calls'] = $message->toolCalls->map(function (ToolCall $toolCall): array {
                        return [
                            'id' => $toolCall->id,
                            'type' => 'function',
                            'function' => [
                                'name' => $toolCall->function->name,
                                'arguments' => json_encode($toolCall->function->arguments),
                            ],
                        ];
                    })->toArray();

                    return $baseMessage;
                }

                // Handle all other message types
                $formattedMessage = [
                    'role' => $message->role()->value,
                    'content' => $this->mapContentForInput($message->content()),
                ];

                return $formattedMessage;
            })
            ->values()
            ->toArray();
    }

    /**
     * Map content to the OpenAI Responses API format.
     *
     * @param string|array<int, \Cortex\LLM\Contracts\Content>|null $content
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapContentForInput(string|array|null $content): array
    {
        if ($content === null) {
            return [];
        }

        if (is_string($content)) {
            return [
                [
                    'type' => 'input_text',
                    'text' => $content,
                ],
            ];
        }

        return array_map(function (mixed $item): array {
            if ($item instanceof ImageContent) {
                $this->supportsFeatureOrFail(ModelFeature::Vision);

                return [
                    'type' => 'input_image',
                    'image_url' => $item->url,
                    'detail' => 'auto', // Default detail level
                ];
            }

            if ($item instanceof AudioContent) {
                $this->supportsFeatureOrFail(ModelFeature::AudioInput);

                return [
                    'type' => 'input_audio',
                    'data' => $item->base64Data,
                    'format' => $item->format,
                ];
            }

            if ($item instanceof FileContent) {
                return [
                    'type' => 'input_file',
                    'file_id' => $item->fileName, // Assuming file_id should be the fileName
                ];
            }

            if ($item instanceof TextContent) {
                return [
                    'type' => 'input_text',
                    'text' => $item->text ?? '',
                ];
            }

            // Handle ReasoningContent and ToolContent
            if ($item instanceof ReasoningContent) {
                return [
                    'type' => 'input_text',
                    'text' => $item->reasoning,
                ];
            }

            // Fallback for unknown content types
            return [];
        }, $content);
    }
}
