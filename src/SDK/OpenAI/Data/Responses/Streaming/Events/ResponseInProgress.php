<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;
use Cortex\SDK\OpenAI\Data\Responses\Response;

final class ResponseInProgress extends AbstractStreamEvent implements StreamEvent
{
    public function __construct(
        public Response $response,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return (new self(
            response: Response::from($payload['response']),
        ))->setRaw($payload);
    }
}
