<?php

declare(strict_types=1);

namespace Cortex\Tools;

class OpenAITool
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        protected string $type,
        protected array $parameters,
    ) {}
}
