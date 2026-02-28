<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Override;
use JsonException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;
use Cortex\JsonRepair\Exceptions\JsonRepairException;

use function Cortex\JsonRepair\json_repair_decode;

class JsonOutputParser extends AbstractOutputParser
{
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
            return json_repair_decode($output, omitEmptyValues: true);
        } catch (JsonRepairException|JsonException $e) {
            throw OutputParserException::failed('Could not parse JSON from output.', $output, previous: $e);
        }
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
