<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ReasoningEncryptedValue extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ReasoningEncryptedValue;

    /**
     * @param 'message'|'tool-call' $subtype
     */
    public function __construct(
        public string $subtype = 'message',
        public string $entityId = '',
        public string $encryptedValue = '',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'subtype' => $this->subtype,
            'entityId' => $this->entityId,
            'encryptedValue' => $this->encryptedValue,
        ]);
    }
}
