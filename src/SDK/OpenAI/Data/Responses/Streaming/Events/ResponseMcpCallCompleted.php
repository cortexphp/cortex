<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Streaming\Events;

use Cortex\SDK\OpenAI\Contracts\StreamEvent;

final class ResponseMcpCallCompleted extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param array<string, mixed> $result
     */
    public function __construct(
        public string $itemId,
        public int $outputIndex,
        public array $result,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            itemId: $payload['item_id'],
            outputIndex: $payload['output_index'],
            result: $payload['result'] ?? [],
        )->setRaw($payload);
    }
}
