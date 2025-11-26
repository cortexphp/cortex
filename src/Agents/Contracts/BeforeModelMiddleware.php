<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Cortex\Contracts\Pipeable;

/**
 * Middleware that runs before the LLM model call.
 * Extends Pipeable to ensure RuntimeConfig is available as the second parameter.
 */
interface BeforeModelMiddleware extends Pipeable {}
