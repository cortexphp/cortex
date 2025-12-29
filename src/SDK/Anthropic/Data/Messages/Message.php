<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

use Saloon\Http\Response;
use InvalidArgumentException;

final class Message
{
    private ?Response $response = null;

    private ?Meta $meta = null;

    public function __construct(
        public string $model,
        public string $id,
        public string $type,
        public string $role,
        public array $content,
        public ?string $stopReason = null,
        public ?string $stopSequence = null,
        public ?Usage $usage = null,
    ) {}

    public static function from(array $payload): self
    {
        $content = array_map(function (array $content): TextContentBlock|ThinkingContentBlock|RedactedThinkingContentBlock|ToolUseContentBlock|ServerToolUseContentBlock|WebSearchToolResultContentBlock {
            return match ($content['type']) {
                'text' => TextContentBlock::from($content),
                'thinking' => ThinkingContentBlock::from($content),
                'redacted_thinking' => RedactedThinkingContentBlock::from($content),
                'tool_use' => ToolUseContentBlock::from($content),
                'server_tool_use' => ServerToolUseContentBlock::from($content),
                'web_search_tool_result' => WebSearchToolResultContentBlock::from($content),
                default => throw new InvalidArgumentException('Invalid content type: ' . $content['type']),
            };
        }, $payload['content']);

        return new self(
            model: $payload['model'],
            id: $payload['id'],
            type: $payload['type'],
            role: $payload['role'],
            content: $content,
            stopReason: $payload['stop_reason'] ?? null,
            stopSequence: $payload['stop_sequence'] ?? null,
            usage: $payload['usage'] ? Usage::from($payload['usage']) : null,
        );
    }

    public static function fromResponse(Response $response): self
    {
        return self::from($response->json())
            ->setResponse($response);
    }

    public function setResponse(Response $response): self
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

    public function getResponse(): ?Response
    {
        return $this->response;
    }

    public function getMeta(): ?Meta
    {
        return $this->meta;
    }
}
