<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Data\Responses;

use Generator;
use IteratorAggregate;
use Saloon\Http\Response;
use Psr\Http\Message\StreamInterface;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\Done;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\Unknown;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCreated;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFailed;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseIncomplete;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputItemAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputItemDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseContentPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseContentPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseRefusalDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseRefusalDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFunctionCallArgumentsDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFileSearchCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFileSearchCallSearching;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseFileSearchCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseWebSearchCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseWebSearchCallSearching;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseWebSearchCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningTextDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningTextDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallGenerating;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallPartialImage;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseImageGenerationCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallExecuting;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallFailed;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseQueued;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseOutputTextAnnotationAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningSummaryPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningContentPartAdded;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseReasoningContentPartDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallInterpreting;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallCodeDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseCodeInterpreterCallCodeDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallArgumentsDelta;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpCallArgumentsDone;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpListToolsInProgress;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpListToolsCompleted;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\ResponseMcpListToolsFailed;
use Cortex\SDK\OpenAI\Data\Responses\Streaming\Events\Error;

/**
 * @implements IteratorAggregate<int, \Cortex\SDK\OpenAI\Contracts\StreamEvent>
 */
final readonly class ResponseStream implements IteratorAggregate
{
    public function __construct(
        private Response $response,
    ) {}

    /**
     * Get an iterator for the stream.
     *
     * @return \Generator<\Cortex\SDK\OpenAI\Contracts\StreamEvent>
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
                'response.created' => ResponseCreated::from($payload),
                'response.queued' => ResponseQueued::from($payload),
                'response.in_progress' => ResponseInProgress::from($payload),
                'response.completed' => ResponseCompleted::from($payload),
                'response.failed' => ResponseFailed::from($payload),
                'response.incomplete' => ResponseIncomplete::from($payload),
                'response.output_item.added' => ResponseOutputItemAdded::from($payload),
                'response.output_item.done' => ResponseOutputItemDone::from($payload),
                'response.content_part.added' => ResponseContentPartAdded::from($payload),
                'response.content_part.done' => ResponseContentPartDone::from($payload),
                'response.output_text.delta' => ResponseOutputTextDelta::from($payload),
                'response.output_text.done' => ResponseOutputTextDone::from($payload),
                'response.output_text.annotation.added' => ResponseOutputTextAnnotationAdded::from($payload),
                'response.refusal.delta' => ResponseRefusalDelta::from($payload),
                'response.refusal.done' => ResponseRefusalDone::from($payload),
                'response.function_call_arguments.delta' => ResponseFunctionCallArgumentsDelta::from($payload),
                'response.function_call_arguments.done' => ResponseFunctionCallArgumentsDone::from($payload),
                'response.file_search_call.in_progress' => ResponseFileSearchCallInProgress::from($payload),
                'response.file_search_call.searching' => ResponseFileSearchCallSearching::from($payload),
                'response.file_search_call.completed' => ResponseFileSearchCallCompleted::from($payload),
                'response.web_search_call.in_progress' => ResponseWebSearchCallInProgress::from($payload),
                'response.web_search_call.searching' => ResponseWebSearchCallSearching::from($payload),
                'response.web_search_call.completed' => ResponseWebSearchCallCompleted::from($payload),
                'response.reasoning_summary_part.added' => ResponseReasoningSummaryPartAdded::from($payload),
                'response.reasoning_summary_part.done' => ResponseReasoningSummaryPartDone::from($payload),
                'response.reasoning_summary_text.delta' => ResponseReasoningSummaryTextDelta::from($payload),
                'response.reasoning_summary_text.done' => ResponseReasoningSummaryTextDone::from($payload),
                'response.reasoning_content_part.added' => ResponseReasoningContentPartAdded::from($payload),
                'response.reasoning_content_part.done' => ResponseReasoningContentPartDone::from($payload),
                'response.reasoning_text.delta' => ResponseReasoningTextDelta::from($payload),
                'response.reasoning_text.done' => ResponseReasoningTextDone::from($payload),
                'response.image_generation_call.in_progress' => ResponseImageGenerationCallInProgress::from($payload),
                'response.image_generation_call.generating' => ResponseImageGenerationCallGenerating::from($payload),
                'response.image_generation_call.partial_image' => ResponseImageGenerationCallPartialImage::from($payload),
                'response.image_generation_call.completed' => ResponseImageGenerationCallCompleted::from($payload),
                'response.code_interpreter_call.in_progress' => ResponseCodeInterpreterCallInProgress::from($payload),
                'response.code_interpreter_call.executing' => ResponseCodeInterpreterCallExecuting::from($payload),
                'response.code_interpreter_call.interpreting' => ResponseCodeInterpreterCallInterpreting::from($payload),
                'response.code_interpreter_call.code.delta' => ResponseCodeInterpreterCallCodeDelta::from($payload),
                'response.code_interpreter_call.code.done' => ResponseCodeInterpreterCallCodeDone::from($payload),
                'response.code_interpreter_call.completed' => ResponseCodeInterpreterCallCompleted::from($payload),
                'response.mcp_call.in_progress' => ResponseMcpCallInProgress::from($payload),
                'response.mcp_call.arguments.delta' => ResponseMcpCallArgumentsDelta::from($payload),
                'response.mcp_call.arguments.done' => ResponseMcpCallArgumentsDone::from($payload),
                'response.mcp_call.completed' => ResponseMcpCallCompleted::from($payload),
                'response.mcp_call.failed' => ResponseMcpCallFailed::from($payload),
                'response.mcp_list_tools.in_progress' => ResponseMcpListToolsInProgress::from($payload),
                'response.mcp_list_tools.completed' => ResponseMcpListToolsCompleted::from($payload),
                'response.mcp_list_tools.failed' => ResponseMcpListToolsFailed::from($payload),
                'error' => Error::from($payload),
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
