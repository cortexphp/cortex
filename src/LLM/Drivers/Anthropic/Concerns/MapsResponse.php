<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic\Concerns;

use DateTimeImmutable;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\SDK\Anthropic\Data\Messages\Message as MessageResponse;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\TextContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\ToolUseContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\ThinkingContentBlock;
use Cortex\SDK\Anthropic\Data\Messages\ContentBlocks\RedactedThinkingContentBlock;

/** @mixin \Cortex\LLM\Drivers\Anthropic\AnthropicChat */
trait MapsResponse
{
    /**
     * Map a standard (non-streaming) response to a ChatResult.
     */
    protected function mapResponse(MessageResponse $message, bool $isCached = false): ChatResult
    {
        $usage = $this->mapUsage($message->usage);
        $finishReason = $this->mapFinishReason($message->stopReason);
        $meta = $message->getMeta();

        /** @var \Illuminate\Support\Collection<int, \Cortex\SDK\Anthropic\Contracts\ContentBlock> $contentCollection */
        $contentCollection = collect($message->content);
        /** @var \Illuminate\Support\Collection<int, ToolUseContentBlock> $toolUseBlocks */
        $toolUseBlocks = $contentCollection->filter(fn(object $content): bool => $content instanceof ToolUseContentBlock);
        $toolCalls = $toolUseBlocks
            ->map(function (ToolUseContentBlock $content): ToolCall {
                return new ToolCall(
                    $content->id,
                    new FunctionCall(
                        $content->name,
                        $content->input,
                    ),
                );
            })
            ->values()
            ->all();

        $generation = new ChatGeneration(
            message: new AssistantMessage(
                content: $this->mapContent($message->content),
                toolCalls: new ToolCallCollection($toolCalls),
                metadata: new ResponseMetadata(
                    id: $message->id ?? 'unknown',
                    model: $message->model,
                    provider: $this->modelProvider,
                    finishReason: $finishReason,
                    usage: $usage,
                    processingTime: $meta?->processingTime,
                    providerMetadata: $meta->raw ?? [],
                ),
                id: $message->id,
            ),
            createdAt: $meta->createdAt ?? new DateTimeImmutable(),
            finishReason: $finishReason,
        );

        $generation = $this->applyOutputParserIfApplicable($generation);

        /** @var array<string, mixed>|null $rawResponse */
        $rawResponse = $this->includeRaw
            ? $message->getResponse()->json()
            : null;

        return new ChatResult(
            $generation,
            $usage,
            $rawResponse, // @phpstan-ignore argument.type
            metadata: [
                'is_cached' => $isCached,
            ],
        );
    }

    /**
     * @param array<int, \Cortex\SDK\Anthropic\Contracts\ContentBlock> $content
     *
     * @return array<int, \Cortex\LLM\Data\Messages\Content\TextContent|\Cortex\LLM\Data\Messages\Content\ReasoningContent>
     */
    protected function mapContent(array $content): array
    {
        return collect($content)
            ->reject(fn(object $content): bool => $content instanceof ToolUseContentBlock)
            ->map(function (object $content): mixed {
                return match (true) {
                    $content instanceof TextContentBlock => new TextContent($content->text),
                    $content instanceof ThinkingContentBlock => new ReasoningContent($content->thinking, metadata: [
                        'signature' => $content->signature,
                        'type' => 'thinking',
                    ]),
                    $content instanceof RedactedThinkingContentBlock => new ReasoningContent($content->data, metadata: [
                        'text' => $content->text,
                        'type' => 'redacted_thinking',
                    ]),
                    default => null,
                };
            })
            ->filter()
            ->values()
            ->all();
    }
}
