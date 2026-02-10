<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use DateTimeImmutable;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\SDK\OpenAI\Data\Responses\Response;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\SDK\OpenAI\Data\Responses\Message\Refusal;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use Cortex\SDK\OpenAI\Data\Responses\Message\OutputText;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\MessageOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\ReasoningOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\FunctionToolCallOutputItem;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsResponse
{
    /**
     * Map a standard (non-streaming) response to a ChatResult.
     */
    protected function mapResponse(Response $response): ChatResult
    {
        $output = collect($response->output);
        $usage = $this->mapUsage($response->usage);
        $finishReason = $this->mapFinishReason($response->status);
        $meta = $response->getMeta();

        /** @var MessageOutputItem|null $outputMessage */
        $outputMessage = $output->filter(fn(object $item): bool => $item instanceof MessageOutputItem)->first();

        $textContent = null;

        if ($outputMessage !== null) {
            $outputMessageContent = collect($outputMessage->content);

            if ($outputMessageContent->contains(fn(object $item): bool => $item instanceof Refusal)) {
                /** @var Refusal $refusal */
                $refusal = $outputMessageContent->first(fn(object $item): bool => $item instanceof Refusal);

                throw new LLMException('LLM refusal: ' . $refusal->reason);
            }

            /** @var OutputText|null $textContent */
            $textContent = $outputMessageContent
                ->filter(fn(object $item): bool => $item instanceof OutputText)
                ->first();
        }

        /** @var \Illuminate\Support\Collection<int, FunctionToolCallOutputItem> $functionToolCalls */
        $functionToolCalls = $output->filter(fn(object $item): bool => $item instanceof FunctionToolCallOutputItem);
        $toolCalls = $functionToolCalls
            ->map(fn(FunctionToolCallOutputItem $toolCall): ToolCall => new ToolCall(
                $toolCall->id,
                new FunctionCall(
                    $toolCall->name,
                    json_decode($toolCall->arguments, true, flags: JSON_THROW_ON_ERROR),
                ),
            ))
            ->values()
            ->all();

        /** @var \Illuminate\Support\Collection<int, ReasoningOutputItem> $reasoningItems */
        $reasoningItems = $output->filter(fn(object $item): bool => $item instanceof ReasoningOutputItem);
        $reasoningContent = $reasoningItems
            ->map(fn(ReasoningOutputItem $reasoning): ReasoningContent => new ReasoningContent(
                reasoning: ($first = collect($reasoning->content)->first()) !== null ? $first->text : '',
                metadata: [
                    'id' => $reasoning->id,
                    'status' => $reasoning->status,
                    'type' => $reasoning->type,
                    'encrypted_content' => $reasoning->encryptedContent,
                    'summary' => array_map(fn(object $s): array => [
                        'text' => $s->text,
                    ], $reasoning->summary),
                ],
            ))
            ->all();

        $content = [...$reasoningContent];

        if ($textContent !== null) {
            $content[] = new TextContent($textContent->text);
        }

        $generation = new ChatGeneration(
            message: new AssistantMessage(
                content: $content !== [] ? $content : null,
                toolCalls: $toolCalls !== [] ? new ToolCallCollection($toolCalls) : null,
                metadata: new ResponseMetadata(
                    id: $response->id,
                    model: $response->model,
                    provider: $this->modelProvider,
                    finishReason: $finishReason,
                    usage: $usage,
                    processingTime: $meta?->processingTime,
                    providerMetadata: $meta->raw ?? [],
                ),
                id: $outputMessage?->id,
            ),
            createdAt: $response->createdAt instanceof DateTimeImmutable
                ? $response->createdAt
                : DateTimeImmutable::createFromInterface($response->createdAt),
            finishReason: $finishReason,
        );

        $generation = $this->applyOutputParserIfApplicable($generation);

        /** @var array<string, mixed>|null $rawResponse */
        $rawResponse = $this->includeRaw
            ? $response->getResponse()?->json()
            : null;

        return new ChatResult(
            $generation,
            $usage,
            $rawResponse, // @phpstan-ignore argument.type
        );
    }
}
