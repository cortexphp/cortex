<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

/**
 * Middleware that runs after the LLM model call.
 */
interface AfterModelMiddleware extends Middleware {}
