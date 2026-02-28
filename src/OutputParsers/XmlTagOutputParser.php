<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Override;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;

class XmlTagOutputParser extends AbstractOutputParser
{
    protected const array CLOSED_TAG_PATTERNS = [
        '/```xml\s*<([^>]+)>(.*?)<\/\1>\s*```/s', // Code block with correct language identifier
        '/```(?:\w+)?\s*<([^>]+)>(.*?)<\/\1>\s*```/s', // Code block without language identifier
        '/```(?:\w+)?\s*<([^>]+)>(.*?)<\/\1>\s*/s', // Code block without closing backticks
        '/<([^>]+)>((?:(?!<\1).)*?)<\/\1>/s', // Without any code block, non-greedy and avoiding nested tags
    ];

    protected const array UNCLOSED_TAG_PATTERNS = [
        '/```xml\s*<([^>]+)>(.*?)(?:<\/\1>|\s*$)/s', // Code block with correct language identifier
        '/```(?:\w+)?\s*<([^>]+)>(.*?)(?:<\/\1>|\s*$)/s', // Code block without language identifier
        '/```(?:\w+)?\s*<([^>]+)>(.*?)(?:<\/\1>|\s*$)/s', // Code block without closing backticks
        '/<([^>]+)>([^<]*?)(?:<\/\1>|\s*$)/s', // Without any code block, non-greedy and avoiding nested tags
    ];

    public function __construct(
        protected ?string $tagName = null,
        protected bool $allowUnclosedTags = true,
        protected bool $strict = true,
    ) {}

    public function parse(ChatGeneration|ChatGenerationChunk|string $output): string
    {
        $output = match (true) {
            $output instanceof ChatGenerationChunk => $output->textSoFar(),
            $output instanceof ChatGeneration => $output->message->text() ?? '',
            default => $output,
        };

        // If a specific tag is requested, look for that tag
        if ($this->tagName !== null) {
            // Try closed tag first
            $pattern = '/<' . preg_quote($this->tagName, '/') . '>((?:(?!<' . preg_quote($this->tagName, '/') . ').)*?)<\/' . preg_quote($this->tagName, '/') . '>/s';

            if (preg_match($pattern, (string) $output, $matches)) {
                return trim($matches[1]);
            }

            // If unclosed tags are allowed, try that pattern
            if ($this->allowUnclosedTags) {
                $pattern = '/<' . preg_quote($this->tagName, '/') . '>([^<]*?)(?:<\/' . preg_quote($this->tagName, '/') . '>|\s*$)/s';

                if (preg_match($pattern, (string) $output, $matches)) {
                    return trim($matches[1]);
                }
            }

            throw OutputParserException::failed(
                sprintf('Could not find content between <%s> tags.', $this->tagName),
                $output,
            );
        }

        // Try closed tags first
        foreach (self::CLOSED_TAG_PATTERNS as $pattern) {
            if (preg_match($pattern, (string) $output, $matches)) {
                return trim($matches[2]);
            }
        }

        // If unclosed tags are allowed, try those patterns
        if ($this->allowUnclosedTags) {
            foreach (self::UNCLOSED_TAG_PATTERNS as $pattern) {
                if (preg_match($pattern, (string) $output, $matches)) {
                    return trim($matches[2]);
                }
            }
        }

        throw OutputParserException::failed('Could not find any XML tag content in output.', $output);
    }

    #[Override]
    public function formatInstructions(): ?string
    {
        if ($this->formatInstructions !== null) {
            return $this->formatInstructions;
        }

        $tagInstructions = $this->tagName !== null
            ? sprintf('Use the <%s> tag to wrap your output.', $this->tagName)
            : 'Use XML tags to wrap your output.';

        return <<<INSTRUCTIONS
            {$tagInstructions}
            The output should be formatted as XML with the following guidelines:
            1. Use properly nested XML tags
            2. All tags must be closed
            3. Tags are case-sensitive

            Example of valid output:
            <think>
            I am thinking about the task
            </think>

            Some output after thinking has finished
            INSTRUCTIONS;
    }
}
