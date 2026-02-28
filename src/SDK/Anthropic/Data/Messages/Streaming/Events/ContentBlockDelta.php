<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages\Streaming\Events;

use InvalidArgumentException;
use Cortex\SDK\Anthropic\Contracts\StreamEvent;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\TextDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\ThinkingDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\CitationsDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\InputJsonDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\SignatureDelta;

final class ContentBlockDelta extends AbstractStreamEvent implements StreamEvent
{
    /**
     * @param int $index The index of the content block in the final message.
     */
    public function __construct(
        public int $index,
        public TextDelta|InputJsonDelta|ThinkingDelta|SignatureDelta|CitationsDelta $delta,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        $delta = match ($payload['delta']['type']) {
            'text_delta' => TextDelta::from($payload['delta']),
            'input_json_delta' => InputJsonDelta::from($payload['delta']),
            'thinking_delta' => ThinkingDelta::from($payload['delta']),
            'signature_delta' => SignatureDelta::from($payload['delta']),
            'citations_delta' => CitationsDelta::from($payload['delta']),
            default => throw new InvalidArgumentException('Invalid delta type: ' . $payload['delta']['type']),
        };

        return new self(
            index: $payload['index'],
            delta: $delta,
        )->setRaw($payload);
    }
}
