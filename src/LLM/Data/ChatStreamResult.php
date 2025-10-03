<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Generator;
use DateTimeImmutable;
use Cortex\LLM\Enums\FinishReason;
use Illuminate\Support\LazyCollection;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @extends LazyCollection<int, \Cortex\LLM\Data\ChatGenerationChunk>
 */
class ChatStreamResult extends LazyCollection
{
    public function streamResponse(): StreamedResponse
    {
        /** @var \Illuminate\Routing\ResponseFactory $responseFactory */
        $responseFactory = response();

        return $responseFactory->eventStream(function (): Generator {
            foreach ($this as $chunk) {
                yield $chunk->message;
            }
        });
    }

    public static function fake(?string $string = null, ?ToolCallCollection $toolCalls = null): self
    {
        return new self(function () use ($string, $toolCalls) {
            $contentSoFar = '';
            $chunks = $string !== null && $string !== '' && $string !== '0' ? preg_split('/(\s+)/', $string, -1, PREG_SPLIT_DELIM_CAPTURE) : [null];

            foreach ($chunks as $index => $chunk) {
                $contentSoFar .= $chunk;

                $isFinal = count($chunks) === $index + 1;

                $chunk = new ChatGenerationChunk(
                    id: 'fake-' . $index,
                    message: new AssistantMessage($chunk, $toolCalls),
                    index: $index,
                    createdAt: new DateTimeImmutable(),
                    finishReason: $isFinal ? FinishReason::Stop : null,
                    usage: new Usage(
                        promptTokens: 0,
                        completionTokens: $index,
                        totalTokens: $index,
                    ),
                    contentSoFar: $contentSoFar,
                    isFinal: $isFinal,
                );

                // $this->dispatchEvent(
                //     $chunk->isFinal
                //         ? new ChatModelEnd($chunk)
                //         : new ChatModelStream($chunk),
                // );

                yield $chunk;
            }
        });
    }
}
