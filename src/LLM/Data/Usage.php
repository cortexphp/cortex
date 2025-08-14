<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, int|float|null>
 */
class Usage implements Arrayable
{
    public int $totalTokens;

    public function __construct(
        public int $promptTokens,
        public ?int $completionTokens = null,
        public ?int $cachedTokens = null,
        public ?int $reasoningTokens = null,
        ?int $totalTokens = null,
        public ?float $inputCost = null,
        public ?float $outputCost = null,
        public ?float $totalCost = null,
    ) {
        $this->totalTokens = $totalTokens ?? $promptTokens + ($completionTokens ?? 0);
        $this->totalCost = $totalCost ?? ($inputCost ?? 0) + ($outputCost ?? 0);
    }

    /**
     * Returns a new usage instance with all values set empty.
     */
    public static function empty(): self
    {
        return new self(0);
    }

    /**
     * Adds the usage of another usage instance to the current instance.
     * Mutates the current instance.
     */
    public function add(self $usage): self
    {
        $this->promptTokens += $usage->promptTokens;
        $this->completionTokens += ($usage->completionTokens ?? 0);
        $this->cachedTokens += ($usage->cachedTokens ?? 0);
        $this->totalTokens += $usage->totalTokens;
        $this->inputCost += ($usage->inputCost ?? 0);
        $this->outputCost += ($usage->outputCost ?? 0);
        $this->totalCost += $usage->totalCost;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'cached_tokens' => $this->cachedTokens,
            'total_tokens' => $this->totalTokens,
            'input_cost' => $this->inputCost,
            'output_cost' => $this->outputCost,
            'total_cost' => $this->totalCost,
        ];
    }
}
