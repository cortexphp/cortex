<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Data\Messages;

use Generator;
use IteratorAggregate;
use Saloon\Http\Response;
use Psr\Http\Message\StreamInterface;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\Ping;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\Unknown;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\MessageStart;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStop;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockDelta;
use Cortex\SDK\Anthropic\Data\Messages\Streaming\Events\ContentBlockStart;

/**
 * @implements IteratorAggregate<int, \Cortex\SDK\Anthropic\Contracts\StreamEvent>
 */
final readonly class MessageStream implements IteratorAggregate
{
    public function __construct(
        private Response $response,
    ) {}

    /**
     * Get an iterator for the stream.
     *
     * @return \Generator<\Cortex\SDK\Anthropic\Contracts\StreamEvent>
     */
    public function getIterator(): Generator
    {
        $psrResponse = $this->response->getPsrResponse();
        $meta = Meta::from($this->response->headers()->all());

        while (! $psrResponse->getBody()->eof()) {
            $line = $this->readLine($psrResponse->getBody());

            if (! str_starts_with($line, 'data:')) {
                continue;
            }

            $data = trim(substr($line, strlen('data:')));

            $payload = json_decode($data, true, flags: JSON_THROW_ON_ERROR);

            $event = match ($payload['type']) {
                'message_start' => MessageStart::from($payload),
                'message_delta' => MessageDelta::from($payload),
                'message_stop' => MessageStop::from($payload),
                'content_block_start' => ContentBlockStart::from($payload),
                'content_block_delta' => ContentBlockDelta::from($payload),
                'content_block_stop' => ContentBlockStop::from($payload),
                'ping' => Ping::from($payload),
                default => Unknown::from($payload),
            };

            $event->setMeta($meta);

            yield $event;
        }
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    public static function fromResponse(Response $response): self
    {
        return new self($response);
    }

    private function readLine(StreamInterface $stream): string
    {
        $buffer = '';

        while (! $stream->eof()) {
            if ('' === ($byte = $stream->read(1))) {
                return $buffer;
            }

            $buffer .= $byte;

            if ($byte === "\n") {
                break;
            }
        }

        return $buffer;
    }
}
