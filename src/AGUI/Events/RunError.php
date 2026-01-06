<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class RunError extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::RunError;

    public function __construct(
        public string $message = '',
        public ?string $code = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'message' => $this->message,
            'code' => $this->code,
        ]);
    }
}
