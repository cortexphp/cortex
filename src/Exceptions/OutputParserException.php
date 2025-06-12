<?php

declare(strict_types=1);

namespace Cortex\Exceptions;

use Exception;
use Throwable;
use Cortex\Contracts\CortexException;

class OutputParserException extends Exception implements CortexException
{
    protected mixed $errorContent = null;

    public function setErrorContent(mixed $errorContent): static
    {
        $this->errorContent = $errorContent;

        return $this;
    }

    public function getErrorContent(): mixed
    {
        return $this->errorContent;
    }

    public static function failed(string $message, mixed $errorContent = null, ?Throwable $previous = null): self
    {
        $exception = new self($message, previous: $previous);

        if ($errorContent !== null) {
            $exception->setErrorContent($errorContent);
        }

        return $exception;
    }
}
