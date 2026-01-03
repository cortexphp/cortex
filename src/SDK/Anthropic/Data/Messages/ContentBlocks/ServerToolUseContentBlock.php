<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\ContentBlocks;

use Cortex\SDK\Anthropic\Contracts\ContentBlock;

final class ServerToolUseContentBlock implements ContentBlock
{
    public string $type = 'server_tool_use';

    /**
     * @param array<string, mixed> $input
     */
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
