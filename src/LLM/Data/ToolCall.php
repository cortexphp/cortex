<?php

declare(strict_types=1);

namespace Cortex\LLM\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ToolCall implements Arrayable
{
    public const string TYPE = 'function';

    public function __construct(
        public string $id,
        public FunctionCall $function,
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => self::TYPE,
            'function' => $this->function->toArray(),
        ];
    }
}
