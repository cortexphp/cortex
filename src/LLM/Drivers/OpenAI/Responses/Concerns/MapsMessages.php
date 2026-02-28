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
            ->flatMap(fn(Message $message): array => match (true) {
                $message instanceof ToolMessage => [$this->mapToolMessage($message)],
                $message instanceof AssistantMessage && $message->toolCalls?->isNotEmpty() => $this->mapAssistantMessageWithToolCalls($message),
                default => [[
                    'role' => $message->role()->value,
                    'content' => $this->mapContentForInput($message->content()),
                ]],
            })
            ->values()
            ->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapToolMessage(ToolMessage $message): array
    {
        $output = $message->text();

        if ($output === null) {
            $encodedOutput = json_encode($this->mapContentForInput($message->content()));
            $output = $encodedOutput !== false ? $encodedOutput : '';
        }

        return [
            'type' => 'function_call_output',
            'call_id' => $message->id,
            'output' => $output,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function mapAssistantMessageWithToolCalls(AssistantMessage $message): array
    {
        $mapped = [];

        $content = $this->mapAssistantContentForInput($message->content());

        if ($content !== []) {
            $mapped[] = [
                'role' => $message->role()->value,
                'content' => $content,
            ];
        }

        foreach ($message->toolCalls as $toolCall) {
            /** @var ToolCall $toolCall */
            $arguments = $toolCall->function->delta;

            if ($arguments === null) {
                $encodedArguments = json_encode($toolCall->function->arguments);
                $arguments = $encodedArguments !== false ? $encodedArguments : '{}';
            }

            $mapped[] = [
                'type' => 'function_call',
                'call_id' => $toolCall->id,
                'name' => $toolCall->function->name,
                'arguments' => $arguments,
            ];
        }

        return $mapped;
    }

    /**
     * Map assistant message content for the Responses API input.
     *
     * ReasoningContent is excluded because the Responses API does not
     * accept it back in the `input` field of subsequent requests.
     *
     * @param string|array<int, \Cortex\LLM\Contracts\Content>|null $content
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapAssistantContentForInput(string|array|null $content): array
    {
        if ($content === null) {
            return [];
        }

        if (is_string($content)) {
            return [
                [
                    'type' => 'output_text',
                    'text' => $content,
                ],
            ];
        }

        $mapped = [];

        foreach ($content as $item) {
            // Skip reasoning content — the Responses API doesn't accept it in input
            if ($item instanceof ReasoningContent) {
                continue;
            }

            if ($item instanceof TextContent) {
                $mapped[] = [
                    'type' => 'output_text',
                    'text' => $item->text ?? '',
                ];
            }
        }

        return $mapped;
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
            return match (true) {
                $item instanceof ImageContent => $this->mapImageContent($item),
                $item instanceof AudioContent => $this->mapAudioContent($item),
                $item instanceof FileContent => [
                    'type' => 'input_file',
                    'file_id' => $item->fileName,
                ],
                $item instanceof TextContent => [
                    'type' => 'input_text',
                    'text' => $item->text ?? '',
                ],
                $item instanceof ReasoningContent => [
                    'type' => 'input_text',
                    'text' => $item->reasoning,
                ],
                default => [],
            };
        }, $content);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapImageContent(ImageContent $item): array
    {
        $this->supportsFeatureOrFail(ModelFeature::Vision);

        return [
            'type' => 'input_image',
            'image_url' => $item->url,
            'detail' => 'auto',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAudioContent(AudioContent $item): array
    {
        $this->supportsFeatureOrFail(ModelFeature::AudioInput);

        return [
            'type' => 'input_audio',
            'data' => $item->base64Data,
            'format' => $item->format,
        ];
    }
}
