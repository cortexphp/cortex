<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Cortex\LLM\Enums\FinishReason;
use Cortex\ModelInfo\Enums\ModelProvider;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ResponseMetadata implements Arrayable
{
    /**
     * @param array<string, mixed> $providerMetadata
     */
    public function __construct(
        public string $id,
        public string $model,
        public ModelProvider $provider,
        public ?FinishReason $finishReason = null,
        public ?Usage $usage = null,
        public ?int $processingTime = null,
        public array $providerMetadata = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'model' => $this->model,
            'provider' => $this->provider->value,
            'finish_reason' => $this->finishReason?->value,
            'usage' => $this->usage?->toArray(),
            'processing_time_ms' => $this->processingTime,
            'provider_metadata' => $this->providerMetadata,
        ];
    }
}
