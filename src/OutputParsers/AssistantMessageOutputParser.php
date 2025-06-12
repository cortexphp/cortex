<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\AssistantMessage;

class AssistantMessageOutputParser extends AbstractOutputParser
{
    public function parse(ChatGeneration|ChatGenerationChunk|string $output): AssistantMessage
    {
        if (is_string($output)) {
            throw OutputParserException::failed('Expected ChatGeneration, got string', $output);
        }

        return $output->message;
    }
}
