<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

final class Usage
{
    /**
     * @param array<string, mixed>|null $cacheCreation
     * @param array<int, mixed> $serverToolUse
     */
    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
        public ?int $cacheCreationInputTokens = null,
        public ?int $cacheReadInputTokens = null,
        public ?array $cacheCreation = null,
        public ?string $serviceTier = null,
        public array $serverToolUse = [],
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            inputTokens: $payload['input_tokens'] ?? 0,
            outputTokens: $payload['output_tokens'] ?? 0,
            cacheCreationInputTokens: $payload['cache_creation_input_tokens'] ?? null,
            cacheReadInputTokens: $payload['cache_read_input_tokens'] ?? null,
            cacheCreation: $payload['cache_creation'] ?? null,
            serviceTier: $payload['service_tier'] ?? null,
            serverToolUse: $payload['server_tool_use'] ?? [],
        );
    }
}
