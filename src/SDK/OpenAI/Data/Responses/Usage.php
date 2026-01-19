<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses;

final class Usage
{
    /**
     * @param array<string, mixed> $inputTokensDetails
     * @param array<string, mixed> $outputTokensDetails
     */
    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
        public int $totalTokens,
        public array $inputTokensDetails,
        public array $outputTokensDetails,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            inputTokens: $payload['input_tokens'] ?? 0,
            outputTokens: $payload['output_tokens'] ?? 0,
            totalTokens: $payload['total_tokens'] ?? 0,
            inputTokensDetails: $payload['input_token_details'] ?? [],
            outputTokensDetails: $payload['output_token_details'] ?? [],
        );
    }
}
