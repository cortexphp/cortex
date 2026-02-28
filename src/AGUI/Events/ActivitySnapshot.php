<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ActivitySnapshot extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ActivitySnapshot;

    /**
     * @param array<array-key, mixed> $content
     */
    public function __construct(
        public string $messageId = '',
        public string $activityType = '',
        public array $content = [],
        public bool $replace = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
            'activityType' => $this->activityType,
            'content' => $this->content,
            'replace' => $this->replace,
        ]);
    }
}
