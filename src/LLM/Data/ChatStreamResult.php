<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Generator;
use DateTimeImmutable;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Enums\FinishReason;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Support\LazyCollection;
use Cortex\LLM\Streaming\AgUiDataStream;
use Cortex\LLM\Streaming\VercelDataStream;
use Cortex\LLM\Streaming\VercelTextStream;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\LLM\Contracts\StreamingProtocol;
use Cortex\LLM\Streaming\DefaultDataStream;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @extends LazyCollection<int, \Cortex\LLM\Data\ChatGenerationChunk>
 */
class ChatStreamResult extends LazyCollection
{
    public function appendStreamBuffer(RuntimeConfig $config): self
    {
        return new self(function () use ($config): Generator {
            foreach ($this as $chunk) {
                yield $chunk;
            }

            // Drain items from the buffer and dispatch events for them
            if ($config->stream->isNotEmpty()) {
                foreach ($config->stream->drain() as $chunk) {
                    $shouldYieldBeforeEvent = $chunk instanceof ChatGenerationChunk && ! $chunk->type->isEnd();

                    if ($shouldYieldBeforeEvent) {
                        $config->dispatchEvent(
                            event: new RuntimeConfigStreamChunk($config, $chunk),
                            dispatchToGlobalDispatcher: false,
                        );
                    }

                    yield $chunk;

                    if (! $shouldYieldBeforeEvent) {
                        $config->dispatchEvent(
                            event: new RuntimeConfigStreamChunk($config, $chunk),
                            dispatchToGlobalDispatcher: false,
                        );
                    }
                }
            }
        });
    }

    /**
     * Create a streaming response using the Vercel AI SDK protocol.
     */
    public function streamResponse(): StreamedResponse
    {
        return $this->toStreamedResponse(new DefaultDataStream());
    }

    /**
     * Create a plain text streaming response (Vercel AI SDK text format).
     * Streams only the text content without any JSON encoding or metadata.
     *
     * @see https://sdk.vercel.ai/docs/ai-sdk-core/generating-text
     */
    public function vercelTextStreamResponse(): StreamedResponse
    {
        return $this->toStreamedResponse(new VercelTextStream());
    }

    public function vercelDataStreamResponse(): StreamedResponse
    {
        return $this->toStreamedResponse(new VercelDataStream());
    }

    /**
     * Create a streaming response using the AG-UI protocol.
     *
     * @see https://docs.ag-ui.com/concepts/events.md
     */
    public function agUiStreamResponse(): StreamedResponse
    {
        return $this->toStreamedResponse(new AgUiDataStream());
    }

    /**
     * Create a streaming response using a custom streaming protocol.
     */
    public function toStreamedResponse(StreamingProtocol $protocol): StreamedResponse
    {
        /** @var \Illuminate\Routing\ResponseFactory $responseFactory */
        $responseFactory = response();

        return $responseFactory->stream($protocol->streamResponse($this), headers: [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public static function fake(?string $string = null, ?ToolCallCollection $toolCalls = null): self
    {
        return new self(function () use ($string, $toolCalls) {
            $contentSoFar = '';
            $chunks = in_array($string, [null, '', '0'], true) ? [null] : preg_split('/(\s+)/', $string, -1, PREG_SPLIT_DELIM_CAPTURE);

            foreach ($chunks as $index => $chunk) {
                $contentSoFar .= $chunk;

                $isFinal = count($chunks) === $index + 1;

                $chunk = new ChatGenerationChunk(
                    type: ChunkType::TextDelta,
                    id: 'fake-' . $index,
                    message: new AssistantMessage($chunk, $toolCalls),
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
