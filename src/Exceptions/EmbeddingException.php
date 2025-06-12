<?php

declare(strict_types=1);

namespace Cortex\Exceptions;

use Exception;
use Cortex\Contracts\CortexException;

class EmbeddingException extends Exception implements CortexException {}
