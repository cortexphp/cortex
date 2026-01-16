<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Message;

final class OutputText
{
    public string $type = 'output_text';

    /**
     * @param array<string, mixed> $annotations
     * @param array<string, mixed> $logProbs
     */
    public function __construct(
        public string $text,
        public array $annotations = [],
        public array $logProbs = [],
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            text: $payload['text'],
            annotations: $payload['annotations'] ?? [],
            logProbs: $payload['logProbs'] ?? [],
        );
    }
}
