<?php

declare(strict_types=1);

namespace Cortex\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY | Attribute::TARGET_CLASS | Attribute::TARGET_FUNCTION)]
class Description
{
    public function __construct(
        public string $value,
    ) {}
}
