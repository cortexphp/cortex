<?php

declare(strict_types=1);

namespace Cortex\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_FUNCTION)]
class Tool
{
    /**
     * @param string $name The name of the tool.
     * @param string $description A description of what the tool does.
     */
    public function __construct(
        public string $name,
        public string $description,
    ) {}
}
