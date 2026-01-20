<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\OutputItems;

use Cortex\SDK\OpenAI\Contracts\OutputItem;

final class FunctionToolCallOutputItem implements OutputItem
{
    public string $type = 'function_call';

    /**
     * @param 'in_progress'|'completed'|'incomplete' $status
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
        public string $callId,
        public string $status,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            id: $payload['id'],
            name: $payload['name'],
            arguments: json_decode($payload['arguments'], true, flags: JSON_THROW_ON_ERROR),
            callId: $payload['call_id'],
            status: $payload['status'],
        );
    }
}
