<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

final class ToolUseContentBlock
{
    public string $type = 'tool_use';

    public function __construct(
        public string $id,
        public string $name,
        public array $input,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            id: $payload['id'],
            name: $payload['name'],
            input: $payload['input'],
        );
    }
}
