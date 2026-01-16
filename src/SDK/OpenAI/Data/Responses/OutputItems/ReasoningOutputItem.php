<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\OutputItems;

use Illuminate\Support\Arr;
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
            fn(array $summary) => ReasoningSummaryText::from($summary),
            $payload['summary'] ?? []
        );

        $contents = array_map(
            fn(array $content) => ReasoningText::from($content),
            $payload['content'] ?? []
        );

        return new self(
            id: $payload['id'],
            summary: $summaries,
            content: $contents,
            encryptedContent: $payload['encrypted_content'] ?? null,
            status: $payload['status'] ?? 'completed',
        );
    }
}
