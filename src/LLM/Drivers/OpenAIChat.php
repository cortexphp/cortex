<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers;

use Generator;
use Throwable;
use DateTimeImmutable;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\AbstractLLM;
use Illuminate\Support\Arr;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Contracts\Tool;
use OpenAI\Testing\ClientFake;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ChunkType;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Data\FunctionCall;
use Cortex\Events\ChatModelStream;
use Cortex\LLM\Enums\FinishReason;
use Cortex\LLM\Data\ChatGeneration;
use OpenAI\Contracts\ClientContract;
use OpenAI\Responses\StreamResponse;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use OpenAI\Responses\Chat\CreateResponse;
use Cortex\OutputParsers\JsonOutputParser;
use Cortex\Exceptions\OutputParserException;
use Cortex\LLM\Data\Messages\AssistantMessage;
use OpenAI\Responses\Chat\CreateResponseUsage;
use Cortex\LLM\Data\Messages\MessageCollection;
use OpenAI\Responses\Chat\CreateResponseChoice;
use Cortex\LLM\Data\Messages\Content\FileContent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use OpenAI\Responses\Chat\CreateResponseToolCall;
use Cortex\LLM\Data\Messages\Content\AudioContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use OpenAI\Responses\Chat\CreateStreamedResponseChoice;
use OpenAI\Testing\Responses\Fixtures\Chat\CreateResponseFixture;

class OpenAIChat extends AbstractLLM
{
    public function __construct(
        protected readonly ClientContract $client,
        protected string $model,
        protected ModelProvider $modelProvider,
    ) {
        parent::__construct($model, $modelProvider);
    }

    public function invoke(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatResult|ChatStreamResult {
        $messages = $this->resolveMessages($messages);

        $params = $this->buildParams([
            ...$additionalParameters,
            'messages' => $this->mapMessagesForInput($messages),
        ]);

        $this->dispatchEvent(new ChatModelStart($messages, $params));

        try {
            return $this->streaming
                ? $this->mapStreamResponse($this->client->chat()->createStreamed($params))
                : $this->mapResponse($this->client->chat()->create($params));
        } catch (Throwable $e) {
            $this->dispatchEvent(new ChatModelError($params, $e));

            throw $e;
        }
    }

    /**
     * Map a standard (non-streaming) response to a ChatResult.
     */
    protected function mapResponse(CreateResponse $response): ChatResult
    {
        $choice = $response->choices[0];
        $toolCalls = $choice->message->toolCalls === [] ? null : new ToolCallCollection(
            collect($choice->message->toolCalls)
                ->map(fn(CreateResponseToolCall $toolCall): ToolCall => new ToolCall(
                    $toolCall->id,
                    new FunctionCall(
                        $toolCall->function->name,
                        json_decode($toolCall->function->arguments, true, flags: JSON_THROW_ON_ERROR),
                    ),
                ))
                ->values()
                ->all(),
        );

        $usage = $this->mapUsage($response->usage);
        $finishReason = static::mapFinishReason($choice->finishReason ?? null);

        $generations = collect($response->choices)
            ->map(function (CreateResponseChoice $choice) use ($toolCalls, $finishReason, $usage, $response): ChatGeneration {
                $generation = new ChatGeneration(
                    message: new AssistantMessage(
                        content: $choice->message->content,
                        // content: [
                        //     new TextContent($choice->message->content),
                        // ],
                        toolCalls: $toolCalls,
                        metadata: new ResponseMetadata(
                            id: $response->id,
                            model: $response->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $usage,
                        ),
                    ),
                    index: $choice->index,
                    createdAt: DateTimeImmutable::createFromFormat('U', (string) $response->created),
                    finishReason: $finishReason,
                );

                return $this->applyOutputParserIfApplicable($generation);
            })
            ->all();

        $result = new ChatResult(
            $generations,
            $usage,
            $response->toArray(), // @phpstan-ignore argument.type
        );

        $this->dispatchEvent(new ChatModelEnd($result));

        return $result;
    }

    /**
     * Map a streaming response to a ChatStreamResult.
     *
     * @param StreamResponse<\OpenAI\Responses\Chat\CreateStreamedResponse> $response
     *
     * @return ChatStreamResult<ChatGenerationChunk>
     */
    protected function mapStreamResponse(StreamResponse $response): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response): Generator {
            $contentSoFar = '';
            $toolCallsSoFar = [];

            /** @var \OpenAI\Responses\Chat\CreateStreamedResponse $chunk */
            foreach ($response as $chunk) {
                // Grab the usage if available
                $usage = $chunk->usage !== null
                    ? $this->mapUsage($chunk->usage)
                    : null;

                // There may not be a choice, when for example the usage is returned at the end of the stream.
                if ($chunk->choices !== []) {
                    // we only handle a single choice for now when streaming
                    $choice = $chunk->choices[0];
                    $contentSoFar .= $choice->delta->content;

                    // Track tool calls across chunks
                    foreach ($choice->delta->toolCalls as $toolCall) {
                        // If this chunk has an ID and name, it's the start of a new tool call
                        if ($toolCall->id !== null && $toolCall->function->name !== null) {
                            $toolCallsSoFar[] = [
                                'id' => $toolCall->id,
                                'function' => [
                                    'name' => $toolCall->function->name,
                                    'arguments' => $toolCall->function->arguments,
                                ],
                            ];
                        }
                        // If it has arguments, it belongs to the last tool call
                        elseif ($toolCall->function->arguments !== '' && $toolCallsSoFar !== []) {
                            $lastIndex = count($toolCallsSoFar) - 1;
                            $toolCallsSoFar[$lastIndex]['function']['arguments'] .= $toolCall->function->arguments;
                        }
                    }

                    $accumulatedToolCallsSoFar = $toolCallsSoFar === [] ? null : new ToolCallCollection(
                        collect($toolCallsSoFar)
                            ->map(function (array $toolCall): ToolCall {
                                try {
                                    $arguments = (new JsonOutputParser())->parse($toolCall['function']['arguments']);
                                } catch (OutputParserException) {
                                    $arguments = [];
                                }

                                return new ToolCall(
                                    $toolCall['id'],
                                    new FunctionCall(
                                        $toolCall['function']['name'],
                                        $arguments,
                                    ),
                                );
                            })
                            ->values()
                            ->all(),
                    );
                }

                $finishReason = static::mapFinishReason($choice->finishReason ?? null);

                // Determine chunk type based on OpenAI streaming patterns
                $chunkType = $this->resolveOpenAIChunkType($choice, $contentSoFar, $finishReason);

                $chatGenerationChunk = new ChatGenerationChunk(
                    id: $chunk->id,
                    message: new AssistantMessage(
                        content: $choice->delta->content ?? null,
                        toolCalls: $accumulatedToolCallsSoFar ?? null,
                        metadata: new ResponseMetadata(
                            id: $chunk->id,
                            model: $this->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $usage,
                        ),
                    ),
                    index: $choice->index ?? 0,
                    createdAt: DateTimeImmutable::createFromFormat('U', (string) $chunk->created),
                    type: $chunkType,
                    finishReason: $finishReason,
                    usage: $usage,
                    contentSoFar: $contentSoFar,
                    isFinal: $finishReason !== null,
                );

                $chatGenerationChunk = $this->applyOutputParserIfApplicable($chatGenerationChunk);

                $this->dispatchEvent(
                    $chatGenerationChunk->isFinal
                        ? new ChatModelEnd($chatGenerationChunk)
                        : new ChatModelStream($chatGenerationChunk),
                );

                yield $chatGenerationChunk;
            }
        });
    }

    /**
     * Resolve the chunk type based on OpenAI streaming patterns.
     *
     * This method has access to the raw delta structure from OpenAI which contains
     * information that is lost after constructing the ChatGenerationChunk. This allows
     * for more accurate chunk type detection than the generic fallback in ChatGenerationChunk.
     *
     * For example:
     * - We can detect if delta.role is present (first chunk)
     * - We can distinguish between tool call start (has ID+name) vs delta (only arguments)
     * - We can detect the first text content vs subsequent content
     */
    protected function resolveOpenAIChunkType(
        CreateStreamedResponseChoice $choice,
        string $contentSoFar,
        ?FinishReason $finishReason,
    ): ChunkType {
        // If this is the final chunk (has finish_reason)
        if ($finishReason !== null) {
            return match ($finishReason) {
                FinishReason::ToolCalls => ChunkType::ToolInputEnd,
                default => ChunkType::Done,
            };
        }

        // Check if this chunk contains the assistant role (first chunk)
        if (isset($choice->delta->role) && $choice->delta->role === 'assistant') {
            return ChunkType::MessageStart;
        }

        // Check if this chunk starts a tool call (has tool call with ID and name)
        foreach ($choice->delta->toolCalls as $toolCall) {
            if ($toolCall->id !== null && $toolCall->function->name !== null) {
                return ChunkType::ToolInputStart;
            }

            // If it has arguments but no ID/name, it's continuing tool input
            if ($toolCall->function->arguments !== '') {
                return ChunkType::ToolInputDelta;
            }
        }

        // Check if we have text content
        if (isset($choice->delta->content) && $choice->delta->content !== null && $choice->delta->content !== '') {
            // If this is the first text content, it's text start
            if ($contentSoFar === $choice->delta->content) {
                return ChunkType::TextStart;
            }

            // Otherwise it's a text delta
            return ChunkType::TextDelta;
        }

        // Default fallback - this handles empty deltas and other cases
        return ChunkType::TextDelta;
    }

    /**
     * Map the OpenAI usage response to a Usage object.
     */
    protected function mapUsage(CreateResponseUsage $usage): Usage
    {
        return new Usage(
            promptTokens: $usage->promptTokens,
            completionTokens: $usage->completionTokens,
            cachedTokens: $usage->promptTokensDetails?->cachedTokens,
            totalTokens: $usage->totalTokens,
            inputCost: $this->modelProvider->inputCostForTokens($this->model, $usage->promptTokens),
            outputCost: $this->modelProvider->outputCostForTokens($this->model, $usage->completionTokens),
        );
    }

    /**
     * Take the given messages and format them for the OpenAI API.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function mapMessagesForInput(MessageCollection $messages): array
    {
        return $messages
            ->map(function (Message $message) {
                if ($message instanceof ToolMessage) {
                    return [
                        'tool_call_id' => $message->id,
                        'role' => $message->role->value,
                        'content' => $message->content,
                    ];
                }

                if ($message instanceof AssistantMessage && $message->toolCalls?->isNotEmpty()) {
                    $formattedMessage = $message->toArray();

                    // Ensure the function arguments are encoded as a string
                    foreach ($message->toolCalls as $index => $toolCall) {
                        Arr::set(
                            $formattedMessage,
                            'tool_calls.' . $index . '.function.arguments',
                            json_encode($toolCall->function->arguments),
                        );
                    }

                    return $formattedMessage;
                }

                $formattedMessage = $message->toArray();

                if (isset($formattedMessage['content']) && is_array($formattedMessage['content'])) {
                    $formattedMessage['content'] = array_map(function (mixed $content) {
                        if ($content instanceof ImageContent) {
                            $this->supportsFeatureOrFail(ModelFeature::Vision);

                            return [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => $content->url,
                                ],
                            ];
                        }

                        if ($content instanceof AudioContent) {
                            $this->supportsFeatureOrFail(ModelFeature::AudioInput);

                            return [
                                'type' => 'input_audio',
                                'input_audio' => [
                                    'data' => $content->base64Data,
                                    'format' => $content->format,
                                ],
                            ];
                        }

                        return match (true) {
                            $content instanceof TextContent => [
                                'type' => 'text',
                                'text' => $content->text,
                            ],
                            $content instanceof FileContent => [
                                'type' => 'file',
                                'file' => [
                                    'filename' => $content->fileName,
                                    'file_data' => $content->toDataUrl()->toString(),
                                ],
                            ],
                            default => $content,
                        };
                    }, $formattedMessage['content']);
                }

                return $formattedMessage;
            })
            ->values()
            ->toArray();
    }

    protected static function mapFinishReason(?string $finishReason): ?FinishReason
    {
        if ($finishReason === null) {
            return null;
        }

        return match ($finishReason) {
            'stop' => FinishReason::Stop,
            'length' => FinishReason::Length,
            'content_filter' => FinishReason::ContentFilter,
            'tool_calls' => FinishReason::ToolCalls,
            default => FinishReason::Unknown,
        };
    }

    /**
     * @param array<string, mixed> $additionalParameters
     *
     * @return array<string, mixed>
     */
    protected function buildParams(array $additionalParameters): array
    {
        $params = [
            'model' => $this->model,
        ];

        if ($this->structuredOutputConfig !== null) {
            $this->supportsFeatureOrFail(ModelFeature::StructuredOutput);

            $schema = $this->structuredOutputConfig->schema;
            $params['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => $this->structuredOutputConfig->name,
                    'description' => $this->structuredOutputConfig->description ?? $schema->getDescription(),
                    'schema' => $schema->additionalProperties(false)->toArray(),
                    'strict' => $this->structuredOutputConfig->strict,
                ],
            ];
        } elseif ($this->forceJsonOutput) {
            $params['response_format'] = [
                'type' => 'json_object',
            ];
        }

        if ($this->toolConfig !== null) {
            $this->supportsFeatureOrFail(ModelFeature::ToolCalling);

            if (is_string($this->toolConfig->toolChoice)) {
                $toolChoice = [
                    'type' => 'function',
                    'function' => [
                        'name' => $this->toolConfig->toolChoice,
                    ],
                ];
            } else {
                $toolChoice = $this->toolConfig->toolChoice->value;
            }

            $params['tool_choice'] = $toolChoice;
            $params['parallel_tool_calls'] = $this->toolConfig->allowParallelToolCalls;
            $params['tools'] = collect($this->toolConfig->tools)
                ->map(fn(Tool $tool): array => [
                    'type' => 'function',
                    'function' => $tool->format(),
                ])
                ->toArray();
        }

        // Ensure the usage information is returned when streaming
        if ($this->streaming) {
            $params['stream_options'] = [
                'include_usage' => true,
            ];
        }

        $allParams = [
            ...$params,
            ...$this->parameters,
            ...$additionalParameters,
        ];

        if ($this->modelProvider === ModelProvider::OpenAI) {
            if (array_key_exists('max_tokens', $allParams)) {
                // `max_tokens` is deprecated in favour of `max_completion_tokens`
                // https://platform.openai.com/docs/api-reference/chat/create#chat-create-max_tokens
                $allParams['max_completion_tokens'] = $allParams['max_tokens'];
                unset($allParams['max_tokens']);
            }

            if (array_key_exists('temperature', $allParams) && $allParams['temperature'] === null) {
                unset($allParams['temperature']);
            }

            if (array_key_exists('top_p', $allParams) && $allParams['top_p'] === null) {
                unset($allParams['top_p']);
            }
        }

        return $allParams;
    }

    public function getClient(): ClientContract
    {
        return $this->client;
    }

    /**
     * @param array<array-key, \OpenAI\Contracts\ResponseContract<\OpenAI\Responses\Chat\CreateResponse>|\OpenAI\Responses\StreamResponse<\OpenAI\Responses\Chat\CreateStreamedResponse>|string> $responses
     *
     * @phpstan-ignore-next-line
     */
    public static function fake(array $responses, ?string $model = null, ?ModelProvider $modelProvider = null): self
    {
        $client = new ClientFake($responses);

        return new self(
            $client,
            $model ?? CreateResponseFixture::ATTRIBUTES['model'],
            $modelProvider ?? ModelProvider::OpenAI,
        );
    }
}
