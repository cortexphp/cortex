<?php

declare(strict_types=1);

namespace Cortex\LLM\Data\Concerns;

use Cortex\LLM\Enums\StreamingProtocol;
use Cortex\LLM\Contracts\StreamingProtocolDriver;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @mixin \Cortex\LLM\Data\ChatStreamResult */
trait HasStreamResponses
{
    /**
     * Create a streaming response using the Vercel AI SDK protocol.
     */
    public function streamResponse(StreamingProtocol $protocol): StreamedResponse
    {
        return $this->toStreamedResponse($protocol->driver());
    }

    /**
     * Create a streaming response using a custom streaming protocol.
     */
    public function toStreamedResponse(StreamingProtocolDriver $driver): StreamedResponse
    {
        /** @var \Illuminate\Routing\ResponseFactory $responseFactory */
        $responseFactory = response();

        return $responseFactory->stream($driver->streamResponse($this), headers: [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            ...$driver->headers(),
        ]);
    }
}
