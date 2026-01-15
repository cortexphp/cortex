<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

use DateTimeImmutable;
use DateTimeInterface;

final class Meta
{
    /**
     * @param array<string, string> $raw
     */
    public function __construct(
        public array $raw,
        public ?int $processingTime = null,
        public ?DateTimeImmutable $createdAt = null,
    ) {}

    /**
     * @param array<string, string> $payload
     */
    public static function from(array $payload): self
    {
        $createdAt = $payload['Date']
            ? DateTimeImmutable::createFromFormat(DateTimeInterface::RFC7231, $payload['Date'])
            : null;

        $processingTime = isset($payload['x-envoy-upstream-service-time'])
            ? (int) $payload['x-envoy-upstream-service-time']
            : null;

        $filteredMetadata = array_filter(
            $payload,
            static function (string $value, string $key): bool {
                return str_starts_with($key, 'anthropic-') || $key === 'request-id';
            },
            ARRAY_FILTER_USE_BOTH,
        );

        return new self($filteredMetadata, $processingTime, $createdAt);
    }
}
