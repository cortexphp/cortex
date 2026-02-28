<?php

declare(strict_types=1);

namespace Cortex\LLM\Contracts;

use Closure;
use Cortex\LLM\Data\ChatStreamResult;

interface StreamingProtocolDriver
{
    /**
     * Stream the response from the LLM.
     */
    public function streamResponse(ChatStreamResult $result): Closure;

    /**
     * Get any additional headers for the streaming response.
     *
     * @return array<string, string>
     */
    public function headers(): array;
}
