<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Cortex\Pipeline\Context;

class RuntimeConfig
{
    public function __construct(
        public Context $context = new Context(),
        public Metadata $metadata = new Metadata(),
    ) {}
}
