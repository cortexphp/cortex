<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ReasoningStart extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ReasoningStart;

    public function __construct(
        public string $messageId = '',
        public ?string $encryptedContent = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
            'encryptedContent' => $this->encryptedContent,
        ]);
    }
}
