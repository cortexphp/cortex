<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\OutputItems;

use Cortex\SDK\OpenAI\Contracts\OutputItem;
use Cortex\SDK\OpenAI\Data\Responses\Reasoning\ReasoningText;
use Cortex\SDK\OpenAI\Data\Responses\Reasoning\ReasoningSummaryText;

final class ReasoningOutputItem implements OutputItem
{
    public string $type = 'reasoning';

    /**
     * @param array<ReasoningSummaryText> $summary
     * @param array<ReasoningText> $content
     * @param 'in_progress'|'completed'|'incomplete' $status
     */
    public function __construct(
        public string $id,
        public array $summary,
        public array $content,
        public string $status,
        public ?string $encryptedContent = null,
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            id: $payload['id'],
            summary: $payload['summary'] ? [
                new ReasoningSummaryText(
                    text: $payload['summary'][0]['text'],
                ),
            ] : [],
            content: [
                new ReasoningText(
                    text: $payload['content'][0]['text'],
                ),
            ],
            encryptedContent: $payload['encrypted_content'] ?? null,
            status: $payload['status'] ?? 'completed',
        );
    }
}
