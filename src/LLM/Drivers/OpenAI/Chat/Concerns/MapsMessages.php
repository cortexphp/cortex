<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Chat\Concerns;

use Illuminate\Support\Arr;
use Cortex\LLM\Contracts\Message;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\FileContent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\AudioContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat */
trait MapsMessages
{
    /**
     * Map the given messages to the OpenAI API format.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapMessagesForInput(MessageCollection $messages): array
    {
        return $messages
            ->map(function (Message $message) {
                if ($message instanceof ToolMessage) {
                    return [
                        'tool_call_id' => $message->id,
                        'role' => $message->role->value,
                        'content' => $message->content,
                    ];
                }

                if ($message instanceof AssistantMessage && $message->toolCalls?->isNotEmpty()) {
                    $formattedMessage = $message->toArray();

                    // Ensure the function arguments are encoded as a string
                    foreach ($message->toolCalls as $index => $toolCall) {
                        Arr::set(
                            $formattedMessage,
                            'tool_calls.' . $index . '.function.arguments',
                            json_encode($toolCall->function->arguments),
                        );
                    }

                    return $formattedMessage;
                }

                $formattedMessage = $message->toArray();

                if (isset($formattedMessage['content']) && is_array($formattedMessage['content'])) {
                    $formattedMessage['content'] = array_map(function (mixed $content) {
                        if ($content instanceof ImageContent) {
                            $this->supportsFeatureOrFail(ModelFeature::Vision);

                            return [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => $content->url,
                                ],
                            ];
                        }

                        if ($content instanceof AudioContent) {
                            $this->supportsFeatureOrFail(ModelFeature::AudioInput);

                            return [
                                'type' => 'input_audio',
                                'input_audio' => [
                                    'data' => $content->base64Data,
                                    'format' => $content->format,
                                ],
                            ];
                        }

                        return match (true) {
                            $content instanceof TextContent => [
                                'type' => 'text',
                                'text' => $content->text,
                            ],
                            $content instanceof FileContent => [
                                'type' => 'file',
                                'file' => [
                                    'filename' => $content->fileName,
                                    'file_data' => $content->toDataUrl()->toString(),
                                ],
                            ],
                            default => $content,
                        };
                    }, $formattedMessage['content']);
                }

                return $formattedMessage;
            })
            ->values()
            ->toArray();
    }
}
