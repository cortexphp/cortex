<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Cortex\Contracts\Pipeable;

/**
 * Middleware that runs before the prompt is processed.
 * Extends Pipeable to ensure RuntimeConfig is available as the second parameter.
 */
interface BeforePromptMiddleware extends Pipeable {}
