<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers;

use Generator;
use Throwable;
use JsonException;
use DateTimeImmutable;
use Cortex\Support\Utils;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\AbstractLLM;
use Illuminate\Support\Arr;
use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Contracts\Tool;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Anthropic\Testing\ClientFake;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Data\FunctionCall;
use Cortex\LLM\Enums\MessageRole;
use Cortex\Events\ChatModelStream;
use Cortex\LLM\Enums\FinishReason;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Anthropic\Contracts\ClientContract;
use Cortex\LLM\Data\ToolCallCollection;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Exceptions\OutputParserException;
use Cortex\Tasks\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Anthropic\Responses\Messages\CreateResponse;
use Anthropic\Responses\Messages\StreamResponse;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Anthropic\Responses\Messages\CreateResponseUsage;
use Anthropic\Responses\Messages\CreateResponseContent;
use Anthropic\Responses\Messages\CreateStreamedResponseUsage;
use Anthropic\Testing\Responses\Fixtures\Messages\CreateResponseFixture;

class AnthropicChat extends AbstractLLM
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
        $messages = Utils::toMessageCollection($messages)->withoutPlaceholders();

        if ($messages->isEmpty()) {
            throw new LLMException('You must provide at least one message to the LLM.');
        }

        // Apply format instructions if applicable.
        if ($this->shouldApplyFormatInstructions && $formatInstructions = $this->outputParser?->formatInstructions()) {
            $messages = static::applyFormatInstructions($messages, $formatInstructions);
        }

        [$systemMessages, $messages] = $messages->partition(
            fn(Message $message): bool => $message instanceof SystemMessage,
        );

        if ($systemMessages->count() > 1) {
            throw new LLMException('Only one system message is supported.');
        }

        $params = $this->buildParams([
            ...$additionalParameters,
            'messages' => static::mapMessagesForInput($messages),
        ]);

        /** @var \Cortex\LLM\Data\Messages\SystemMessage|null $systemMessage */
        $systemMessage = $systemMessages->first();

        if ($systemMessage !== null) {
            $params['system'] = $systemMessage->text();
        }

        $this->dispatchEvent(new ChatModelStart($messages, $params));

        try {
            return $this->streaming
                ? $this->mapStreamResponse($this->client->messages()->createStreamed($params))
                : $this->mapResponse($this->client->messages()->create($params));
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
        $toolCalls = array_filter(
            $response->content,
            fn(CreateResponseContent $content): bool => $content->type === 'tool_use',
        );

        $toolCalls = collect($toolCalls)
            ->map(fn(CreateResponseContent $content): ToolCall => new ToolCall(
                $content->id,
                new FunctionCall($content->name, $content->input ?? []),
            ))
            ->values()
            ->all();

        $toolCalls = $toolCalls !== []
            ? new ToolCallCollection($toolCalls)
            : null;

        $usage = $this->mapUsage($response->usage);
        $finishReason = static::mapFinishReason($response->stop_reason ?? null);

        $generations = collect($response->content)
            ->map(function (CreateResponseContent $content) use ($toolCalls, $finishReason, $usage, $response): ChatGeneration {
                $generation = new ChatGeneration(
                    message: new AssistantMessage(
                        content: $content->text,
                        toolCalls: $toolCalls,
                        metadata: new ResponseMetadata(
                            id: $response->id,
                            model: $response->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $usage,
                        ),
                    ),
                    index: 0,
                    createdAt: new DateTimeImmutable(),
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
     * @param StreamResponse<\Anthropic\Responses\Messages\CreateStreamedResponse> $response
     *
     * @return ChatStreamResult<ChatGenerationChunk>
     */
    protected function mapStreamResponse(StreamResponse $response): ChatStreamResult
    {
        return new ChatStreamResult(function () use ($response): Generator {
            $contentSoFar = '';
            $toolCallsSoFar = [];
            $messageId = null;
            $model = null;
            $finishReason = null;
            $usage = null;
            $currentToolCall = null;

            /** @var \Anthropic\Responses\Messages\CreateStreamedResponse $chunk */
            foreach ($response as $chunk) {
                $chunkDelta = null;
                $accumulatedToolCallsSoFar = null;

                $finishReason = static::mapFinishReason($chunk->delta->stop_reason);

                // Handle different event types
                switch ($chunk->type) {
                    case 'message_start':
                        $messageId = $chunk->message->id;
                        $model = $chunk->message->model;
                        $usage = $chunk->usage !== null ? $this->mapUsage($chunk->usage) : null;
                        break;

                    case 'content_block_start':
                        if ($chunk->content_block_start->type === 'tool_use') {
                            // Start of a new tool call
                            $currentToolCall = [
                                'id' => $chunk->content_block_start->id,
                                'function' => [
                                    'name' => $chunk->content_block_start->name,
                                    'arguments' => '',
                                ],
                            ];
                            $toolCallsSoFar[] = $currentToolCall;
                        }

                        break;

                    case 'content_block_delta':
                        if ($chunk->delta->type === 'text_delta') {
                            // Text content delta
                            $chunkDelta = $chunk->delta->text;
                            $contentSoFar .= $chunkDelta;
                        } elseif ($chunk->delta->type === 'input_json_delta' && $currentToolCall !== null) {
                            // Tool call arguments delta
                            $lastIndex = count($toolCallsSoFar) - 1;

                            if ($lastIndex >= 0) {
                                $toolCallsSoFar[$lastIndex]['function']['arguments'] .= $chunk->delta->partial_json;
                            }
                        }

                        break;

                    case 'content_block_stop':
                        // Content block finished - finalize current tool call if applicable
                        $currentToolCall = null;
                        break;

                    case 'message_delta':
                        if ($chunk->usage !== null) {
                            $usage = $this->mapUsage($chunk->usage);
                        }

                        break;

                    case 'message_stop':
                        // Final event - this will be the last chunk
                        break;

                    case 'ping':
                        // Skip ping events
                        continue 2;
                }

                // Build accumulated tool calls if any exist
                if ($toolCallsSoFar !== []) {
                    $accumulatedToolCallsSoFar = new ToolCallCollection(
                        collect($toolCallsSoFar)
                            ->map(function (array $toolCall): ToolCall {
                                try {
                                    $arguments = json_decode($toolCall['function']['arguments'], true, flags: JSON_THROW_ON_ERROR);
                                } catch (JsonException) {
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

                $isFinal = $finishReason !== null;

                $generationChunk = new ChatGenerationChunk(
                    id: $messageId ?? 'unknown',
                    message: new AssistantMessage(
                        content: $chunkDelta,
                        toolCalls: $accumulatedToolCallsSoFar,
                        metadata: new ResponseMetadata(
                            id: $messageId ?? 'unknown',
                            model: $model ?? $this->model,
                            provider: $this->modelProvider,
                            finishReason: $finishReason,
                            usage: $usage,
                        ),
                    ),
                    index: 0,
                    createdAt: new DateTimeImmutable(),
                    finishReason: $finishReason,
                    usage: $usage,
                    contentSoFar: $contentSoFar,
                    isFinal: $isFinal,
                );

                if ($this->outputParser !== null) {
                    try {
                        $parsedOutput = $this->outputParser->parse($generationChunk);
                        $generationChunk = $generationChunk->cloneWithParsedOutput($parsedOutput);
                    } catch (OutputParserException $e) {
                        $this->outputParserError = $e->getMessage();
                    }
                }

                $this->dispatchEvent(
                    $generationChunk->isFinal
                        ? new ChatModelEnd($generationChunk)
                        : new ChatModelStream($generationChunk),
                );

                yield $generationChunk;
            }
        });
    }

    /**
     * Map the OpenAI usage response to a Usage object.
     */
    protected function mapUsage(CreateResponseUsage|CreateStreamedResponseUsage $usage): Usage
    {
        return new Usage(
            promptTokens: $usage->inputTokens ?? 0,
            completionTokens: $usage->outputTokens ?? null,
            cachedTokens: $usage->cacheCreationInputTokens ?? null,
            inputCost: $this->modelProvider->inputCostForTokens($this->model, $usage->inputTokens ?? 0),
            outputCost: $this->modelProvider->outputCostForTokens($this->model, $usage->outputTokens ?? 0),
        );
    }

    /**
     * Take the given messages and format them for the OpenAI API.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function mapMessagesForInput(MessageCollection $messages): array
    {
        return $messages
            ->map(function (Message $message) {
                if ($message instanceof ToolMessage) {
                    return [
                        'role' => MessageRole::User->value,
                        'content' => [
                            [
                                'type' => 'tool_use',
                                'tool_use_id' => $message->id,
                                'content' => $message->content,
                            ],
                        ],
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
                        return match (true) {
                            $content instanceof TextContent => [
                                'type' => 'text',
                                'text' => $content->text,
                            ],
                            // $content instanceof ImageContent => [
                            //     'type' => 'image_url',
                            //     'image_url' => [
                            //         'url' => $content->urlOrBase64,
                            //     ],
                            // ],
                            // $content instanceof DocumentContent => [
                            //     'type' => 'document',
                            //     'document' => $content->data,
                            // ],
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
            'end_turn' => FinishReason::Stop,
            'max_tokens' => FinishReason::Length,
            'stop_sequence' => FinishReason::StopSequence,
            'tool_use' => FinishReason::ToolCalls,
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
            $this->structuredOutputMode = StructuredOutputMode::Tool;
        } elseif ($this->forceJsonOutput) {
            $this->structuredOutputMode = StructuredOutputMode::Json;
        }

        if ($this->toolConfig !== null) {
            $choice = $this->toolConfig->toolChoice;

            $params['tool_choice'] = match (true) {
                is_string($choice) => [
                    'type' => 'tool',
                    'name' => $choice,
                ],
                default => [
                    'type' => match ($choice) {
                        ToolChoice::Required => 'any',
                        default => $choice,
                    },
                    'disable_parallel_tool_use' => ! $this->toolConfig->allowParallelToolCalls,
                ],
            };

            // TODO: add ProviderTool support for Anthropic e.g. web_search, etc.
            $params['tools'] = collect($this->toolConfig->tools)
                ->map(fn(Tool $tool): array => [
                    'type' => 'custom',
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'input_schema' => $tool->schema()->additionalProperties(false)->toArray(),
                ])
                ->toArray();
        }

        return [
            ...$params,
            ...$this->parameters,
            ...$additionalParameters,
        ];
    }

    public function getClient(): ClientContract
    {
        return $this->client;
    }

    /**
     * @param array<array-key, \Anthropic\Contracts\ResponseContract|\Anthropic\Responses\Messages\StreamResponse|string> $responses
     */
    public static function fake(array $responses, ?string $model = null, ?ModelProvider $modelProvider = null): self
    {
        $client = new ClientFake($responses);

        return new self(
            $client,
            $model ?? CreateResponseFixture::ATTRIBUTES['model'],
            $modelProvider ?? ModelProvider::Anthropic,
        );
    }
}
