<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

/**
 * Middleware that runs before the LLM model call.
 */
interface BeforeModelMiddleware extends Middleware {}
