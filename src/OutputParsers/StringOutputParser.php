<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;

class StringOutputParser extends AbstractOutputParser
{
    public function parse(ChatGeneration|ChatGenerationChunk|string $output): string
    {
        if (is_string($output)) {
            return $output;
        }

        return $output->message->text() ?? throw OutputParserException::failed('No text found in the output.');
    }
}
