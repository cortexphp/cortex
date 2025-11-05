<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Chat\Concerns;

use DateTimeImmutable;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ResponseMetadata;
use OpenAI\Responses\Chat\CreateResponse;
use Cortex\LLM\Data\Messages\AssistantMessage;

/** @mixin \Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat */
trait MapsResponse
{
    /**
     * Map a standard (non-streaming) response to a ChatResult.
     */
    protected function mapResponse(CreateResponse $response): ChatResult
    {
        $choice = $response->choices[0];

        $usage = $this->mapUsage($response->usage);
        $finishReason = $this->mapFinishReason($choice->finishReason);
        $meta = $response->meta();

        $generation = new ChatGeneration(
            message: new AssistantMessage(
                content: $choice->message->content,
                // content: [
                //     new TextContent($choice->message->content),
                // ],
                toolCalls: $this->mapToolCalls($choice->message->toolCalls),
                metadata: new ResponseMetadata(
                    id: $response->id ?? 'unknown',
                    model: $response->model,
                    provider: $this->modelProvider,
                    finishReason: $finishReason,
                    usage: $usage,
                    processingTime: $meta->openai->processingMs,
                    providerMetadata: $meta->toArray(),
                ),
                id: $response->id,
            ),
            createdAt: DateTimeImmutable::createFromFormat('U', (string) $response->created),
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
