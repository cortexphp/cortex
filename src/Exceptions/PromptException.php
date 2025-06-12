<?php

declare(strict_types=1);

namespace Cortex\Exceptions;

use Exception;
use Cortex\Contracts\CortexException;

class PromptException extends Exception implements CortexException {}
