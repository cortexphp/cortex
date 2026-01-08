<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses\Concerns;

use DateTimeImmutable;
use Illuminate\Support\Arr;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ResponseMetadata;
use OpenAI\Contracts\ResponseContract;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\Messages\AssistantMessage;
use OpenAI\Responses\Responses\CreateResponse;
use Cortex\LLM\Data\Messages\Content\TextContent;
use OpenAI\Responses\Responses\Output\OutputMessage;
use Cortex\LLM\Data\Messages\Content\ReasoningContent;
use OpenAI\Responses\Responses\Output\OutputReasoning;
use OpenAI\Responses\Responses\Output\OutputFunctionToolCall;
use OpenAI\Responses\Responses\Output\OutputMessageContentRefusal;
use OpenAI\Responses\Responses\Output\OutputMessageContentOutputText;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses */
trait MapsResponse
{
    /**
     * Map a standard (non-streaming) response to a ChatResult.
     */
    protected function mapResponse(CreateResponse $response): ChatResult
    {
        $output = collect($response->output);
        $usage = $this->mapUsage($response->usage);
        $finishReason = $this->mapFinishReason($response->status);

        /** @var \OpenAI\Responses\Responses\Output\OutputMessage $outputMessage */
        $outputMessage = $output->filter(fn(ResponseContract $item): bool => $item instanceof OutputMessage)->first();

        $outputMessageContent = collect($outputMessage->content);

        if ($outputMessageContent->contains(fn(ResponseContract $item): bool => $item instanceof OutputMessageContentRefusal)) {
            throw new LLMException('LLM refusal: ' . $outputMessageContent->first()->refusal);
        }

        /** @var \OpenAI\Responses\Responses\Output\OutputMessageContentOutputText $textContent */
        $textContent = $outputMessageContent
            ->filter(fn(ResponseContract $item): bool => $item instanceof OutputMessageContentOutputText)
            ->first();

        // TODO: Ignore other provider specific tool calls
        // and only support function tool calls for now
        $toolCalls = $output
            ->filter(fn(ResponseContract $item): bool => $item instanceof OutputFunctionToolCall)
            ->map(fn(OutputFunctionToolCall $toolCall): ToolCall => new ToolCall(
                $toolCall->id,
                new FunctionCall(
                    $toolCall->name,
                    json_decode($toolCall->arguments, true, flags: JSON_THROW_ON_ERROR),
                ),
            ))
            ->values()
            ->all();

        $reasoningContent = $output
            ->filter(fn(ResponseContract $item): bool => $item instanceof OutputReasoning)
            ->map(fn(OutputReasoning $reasoning): ReasoningContent => new ReasoningContent(
                reasoning: Arr::first($reasoning->summary)->text ?? '',
                metadata: [
                    'id' => $reasoning->id,
                    'status' => $reasoning->status,
                    'type' => $reasoning->type,
                    'encrypted_content' => $reasoning->encryptedContent,
                    'summary' => $reasoning->summary,
                ],
            ))
            ->all();

        $generation = new ChatGeneration(
            message: new AssistantMessage(
                content: [
                    ...$reasoningContent,
                    new TextContent($textContent->text),
                ],
                toolCalls: $toolCalls !== [] ? new ToolCallCollection($toolCalls) : null,
                metadata: new ResponseMetadata(
                    id: $response->id,
                    model: $response->model,
                    provider: $this->modelProvider,
                    finishReason: $finishReason,
                    usage: $usage,
                ),
                id: $outputMessage->id,
            ),
            createdAt: DateTimeImmutable::createFromFormat('U', (string) $response->createdAt),
            finishReason: $finishReason,
        );

        $generation = $this->applyOutputParserIfApplicable($generation);

        /** @var array<string, mixed>|null $rawResponse */
        $rawResponse = $this->includeRaw
            ? $response->toArray()
            : null;

        return new ChatResult(
            $generation,
            $usage,
            $rawResponse, // @phpstan-ignore argument.type
        );
    }
}
