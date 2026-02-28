<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Override;
use Exception;
use SimpleXMLElement;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;

class XmlOutputParser extends AbstractOutputParser
{
    protected const array PATTERNS = [
        '/```xml\s*(<.*?>.*?<\/.*?>)\s*```/s', // Code block with correct language identifier
        '/```(?:\w+)?\s*(<.*?>.*?<\/.*?>)\s*```/s', // Code block without language identifier
        '/```(?:\w+)?\s*(<.*?>.*?<\/.*?>)\s*/s', // Code block without closing backticks
        '/(?:\w+)?\s*(<.*?>.*?<\/.*?>)\s*/s', // Without any code block
    ];

    /**
     * @return array<string, mixed>
     */
    public function parse(ChatGeneration|ChatGenerationChunk|string $output): array
    {
        $output = match (true) {
            $output instanceof ChatGenerationChunk => $output->textSoFar(),
            $output instanceof ChatGeneration => $output->message->text() ?? '',
            default => $output,
        };

        try {
            return $this->parseXml($output);
        } catch (Exception) {
            foreach (self::PATTERNS as $pattern) {
                preg_match($pattern, (string) $output, $matches);

                if (isset($matches[1])) {
                    return $this->parseXml($matches[1]);
                }
            }

            throw OutputParserException::failed('Could not parse XML from output.', $output);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function parseXml(string $xml): array
    {
        // Remove any XML declaration if present
        $xml = preg_replace('/<\?xml.*?\?>\s*/s', '', $xml);

        // Get all top-level elements
        preg_match_all('/<([^\/\s>]+)(?:\s[^>]*)?>/i', (string) $xml, $tags);

        // If we have multiple top-level elements or no elements, wrap in root
        if (count($tags[0]) !== 1) {
            $xml = sprintf('<root>%s</root>', $xml);
        }

        // Enable user errors handling
        libxml_use_internal_errors(true);

        try {
            $xml = new SimpleXMLElement($xml);

            return $this->xmlToArray($xml);
        } catch (Exception) {
            throw OutputParserException::failed('Could not parse XML from output.', $xml);
        }
    }

    /**
     * Convert SimpleXMLElement to an associative array.
     *
     * @return array<string, mixed>
     */
    protected function xmlToArray(SimpleXMLElement $xml): array
    {
        $json = json_encode($xml, JSON_THROW_ON_ERROR);

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    #[Override]
    public function formatInstructions(): ?string
    {
        if ($this->formatInstructions !== null) {
            return $this->formatInstructions;
        }

        return <<<'INSTRUCTIONS'
            The output should be formatted as XML with the following guidelines:
            1. Use properly nested XML tags
            2. All tags must be closed
            3. Tags are case-sensitive
            4. Values should be enclosed within tags

            Example of valid XML:
            <person>
                <name>John Doe</name>
                <age>30</age>
                <details>
                    <occupation>Developer</occupation>
                </details>
            </person>
            INSTRUCTIONS;
    }
}
