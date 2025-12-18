<?php

declare(strict_types=1);

namespace Cortex\Support\Traits;

use Closure;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;

/**
 * @mixin \Cortex\Contracts\Pipeable
 */
trait CanPipe
{
    public function pipe(Pipeable|Closure $next): Pipeline
    {
        $pipeline = new Pipeline($this);

        return $pipeline->pipe($next);
    }
}
