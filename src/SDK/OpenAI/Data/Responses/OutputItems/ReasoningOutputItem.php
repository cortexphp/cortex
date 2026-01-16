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
        $summaries = array_map(
            ReasoningSummaryText::from(...),
            $payload['summary'] ?? [],
        );

        $contents = array_map(
            ReasoningText::from(...),
            $payload['content'] ?? [],
        );

        return new self(
            id: $payload['id'],
            summary: $summaries,
            content: $contents,
            status: $payload['status'] ?? 'completed',
            encryptedContent: $payload['encrypted_content'] ?? null,
        );
    }
}
