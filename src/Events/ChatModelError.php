<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;

readonly class ChatModelError
{
    /**
     * @param array<string, mixed> $params
     */
    public function __construct(
        public array $params,
        public Throwable $exception,
    ) {}
}
