<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses;

final class Meta
{
    /**
     * @param array<string, string> $raw
     */
    public function __construct(
        public array $raw,
        public ?int $processingTime = null,
    ) {}

    /**
     * @param array<string, string> $payload
     */
    public static function from(array $payload): self
    {
        $processingTime = isset($payload['openai-processing-ms'])
            ? (int) $payload['openai-processing-ms']
            : null;

        $filteredMetadata = array_filter(
            $payload,
            static fn (mixed $value, string $key): bool =>
                str_starts_with($key, 'openai-') || str_starts_with($key, 'x-'),
            ARRAY_FILTER_USE_BOTH,
        );

        return new self($filteredMetadata, $processingTime);
    }
}
