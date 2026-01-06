<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ActivityDelta extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ActivityDelta;

    /**
     * @param string $messageId Identifier for the target activity message
     * @param string $activityType Activity discriminator (mirrors the value from the most recent snapshot)
     * @param array<array-key, mixed> $patch Array of RFC 6902 JSON Patch operations to apply to the activity data
     */
    public function __construct(
        public string $messageId = '',
        public string $activityType = '',
        public array $patch = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
            'activityType' => $this->activityType,
            'patch' => $this->patch,
        ]);
    }
}
