<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\Reasoning;

final class ReasoningSummaryText
{
    public string $type = 'summary_text';

    public function __construct(
        public string $text,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            text: $payload['text'],
        );
    }
}
