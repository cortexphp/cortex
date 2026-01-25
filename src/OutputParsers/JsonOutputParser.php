<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Override;
use JsonException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;

use function Cortex\JsonRepair\json_repair;

class JsonOutputParser extends AbstractOutputParser
{
    protected const array PATTERNS = [
        '/```json\s*(\{.*?\})\s*```/s', // Code block with correct language identifier
        '/```(?:\w+)?\s*(\{.*?\})\s*```/s', // Code block without language identifier
        '/```(?:\w+)?\s*(\{.*?\})\s*/s', // Code block without closing backticks
        '/(?:\w+)?\s*(\{.*?\})\s*/s', // Without any code block
    ];

    /**
     * @return array<string|int, mixed>
     */
    public function parse(ChatGeneration|ChatGenerationChunk|string $output): array
    {
        $output = match (true) {
            $output instanceof ChatGenerationChunk => $output->textSoFar() ?? '',
            $output instanceof ChatGeneration => $output->message->text() ?? '',
            default => $output,
        };

        try {
            $value = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

            if (! is_array($value)) {
                throw OutputParserException::failed('Could not parse JSON from output.', $output);
            }

            return $value;
        } catch (JsonException) {
            foreach (self::PATTERNS as $pattern) {
                preg_match($pattern, $output, $matches);

                if (isset($matches[1])) {
                    $validJson = $this->handleJsonMatch($matches[1]);

                    if ($validJson !== null) {
                        return $validJson;
                    }
                }
            }

            $validJson = $this->handleJsonMatch($output);

            if (is_array($validJson)) {
                return $validJson;
            }
        }

        throw OutputParserException::failed('Could not parse JSON from output.', $output);
    }

    /**
     * @return array<mixed, mixed>|null
     */
    protected function handleJsonMatch(string $json): ?array
    {
        if (json_validate($json) || json_validate($json = $this->repairJson($json))) {
            return json_decode($json, true);
        }

        return null;
    }

    protected function repairJson(string $json): string
    {
        // Repair objects with just a key and no value defined.
        // Note: This only works for top level at the moment.
        $json = preg_replace('/\{(\s*"\w+"\s*:\s*)\{[^}]*?\}\}/', '{$1{}}', $json);

        return json_repair(
            json: $json,
            omitEmptyValues: true,
        );
    }

    #[Override]
    public function formatInstructions(): ?string
    {
        if ($this->formatInstructions !== null) {
            return $this->formatInstructions;
        }

        return 'You MUST return a JSON object.';
    }
}
