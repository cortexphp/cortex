<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Cortex\SDK\OpenAI\Contracts\OutputItem;
use Saloon\Http\Response as SaloonResponse;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\MessageOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\ReasoningOutputItem;
use Cortex\SDK\OpenAI\Data\Responses\OutputItems\FunctionToolCallOutputItem;

final class Response
{
    private ?SaloonResponse $response = null;

    private ?Meta $meta = null;

    /**
     * @param array<OutputItem> $output
     * @param array<string, mixed>|null $error
     * @param array<string, mixed>|null $incompleteDetails
     * @param string|array<string, mixed> $instructions
     * @param array<string, mixed>|null $reasoning
     * @param array<string, mixed>|null $text
     * @param string|array<string, mixed>|null $toolChoice
     * @param array<string, mixed>|null $metadata
     * @param array<int|string, mixed> $tools
     */
    public function __construct(
        public string $id,
        public string $object,
        public DateTimeInterface $createdAt,
        public string $status,
        public ?DateTimeInterface $completedAt,
        public ?array $error,
        public ?array $incompleteDetails,
        public string|array $instructions,
        public ?int $maxOutputTokens,
        public string $model,
        public array $output,
        public bool $parallelToolCalls,
        public ?string $previousResponseId,
        public ?array $reasoning,
        public ?float $temperature,
        public ?array $text,
        public string|array|null $toolChoice,
        public array $tools,
        public ?float $topP,
        public string $truncation,
        public Usage $usage,
        public ?array $metadata,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function from(array $payload): self
    {
        return new self(
            id: $payload['id'],
            object: $payload['object'],
            createdAt: DateTimeImmutable::createFromTimestamp((int) $payload['created_at']),
            status: $payload['status'],
            completedAt: isset($payload['completed_at']) ? DateTimeImmutable::createFromTimestamp((int) $payload['completed_at']) : null,
            error: $payload['error'] ?? null,
            incompleteDetails: $payload['incomplete_details'] ?? null,
            instructions: $payload['instructions'] ?? [],
            maxOutputTokens: $payload['max_output_tokens'] ?? null,
            model: $payload['model'],
            output: array_map([self::class, 'mapOutputItem'], $payload['output']),
            parallelToolCalls: $payload['parallel_tool_calls'] ?? false,
            previousResponseId: $payload['previous_response_id'] ?? null,
            reasoning: $payload['reasoning'] ?? null,
            temperature: is_numeric($payload['temperature']) ? (float) $payload['temperature'] : null,
            text: $payload['text'] ?? null,
            toolChoice: $payload['tool_choice'] ?? null,
            tools: $payload['tools'] ?? [],
            topP: is_numeric($payload['top_p']) ? (float) $payload['top_p'] : null,
            truncation: $payload['truncation'] ?? 'disabled',
            usage: Usage::from($payload['usage'] ?? []),
            metadata: $payload['metadata'] ?? null,
        );
    }

    public static function fromResponse(SaloonResponse $response): self
    {
        return self::from($response->json())
            ->setResponse($response);
    }

    public function setResponse(SaloonResponse $response): self
    {
        $this->response = $response;
        $this->meta = Meta::from($response->headers()->all());

        return $this;
    }

    public function setMeta(Meta $meta): self
    {
        $this->meta = $meta;

        return $this;
    }

    public function getResponse(): ?SaloonResponse
    {
        return $this->response;
    }

    public function getMeta(): ?Meta
    {
        return $this->meta;
    }

    /**
     * @param array{type: string, ...} $outputItem
     */
    public static function mapOutputItem(array $outputItem): OutputItem
    {
        return match ($outputItem['type']) {
            'message' => MessageOutputItem::from($outputItem),
            'function_call' => FunctionToolCallOutputItem::from($outputItem),
            'reasoning' => ReasoningOutputItem::from($outputItem),
            default => throw new InvalidArgumentException('Invalid output item type: ' . $outputItem['type']),
        };
    }
}
