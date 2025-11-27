<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Concerns;

use Cortex\LLM\Streaming\AgUiDataStream;
use Cortex\LLM\Streaming\VercelDataStream;
use Cortex\LLM\Streaming\VercelTextStream;
use Cortex\LLM\Contracts\StreamingProtocol;
use Cortex\LLM\Streaming\DefaultDataStream;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @mixin \Cortex\LLM\Data\ChatStreamResult */
trait HasStreamResponses
{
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
}
