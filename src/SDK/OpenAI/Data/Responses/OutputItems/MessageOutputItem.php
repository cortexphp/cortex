<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses\OutputItems;

use InvalidArgumentException;
use Cortex\SDK\OpenAI\Contracts\OutputItem;
use Cortex\SDK\OpenAI\Data\Responses\Message\Refusal;
use Cortex\SDK\OpenAI\Data\Responses\Message\OutputText;
use Cortex\SDK\OpenAI\Data\Responses\Reasoning\ReasoningText;

final class MessageOutputItem implements OutputItem
{
    public string $type = 'message';

    /**
     * @param 'in_progress'|'completed'|'incomplete' $status
     * @param array<int, OutputText|Refusal|ReasoningText> $content
     */
    public function __construct(
        public string $id,
        public array $content,
        public string $status,
        public string $role = 'assistant',
    ) {}

    public static function from(array $payload): self
    {
        return new self(
            id: $payload['id'],
            content: array_map([self::class, 'mapContent'], $payload['content']),
            status: $payload['status'],
            role: $payload['role'],
        );
    }

    /**
     * @param array<string, mixed> $content
     */
    public static function mapContent(array $content): OutputText|Refusal|ReasoningText
    {
        return match ($content['type']) {
            'output_text' => OutputText::from($content),
            'refusal' => Refusal::from($content),
            'reasoning_text' => ReasoningText::from($content),
            default => throw new InvalidArgumentException('Invalid content type: ' . $content['type']),
        };
    }
}
