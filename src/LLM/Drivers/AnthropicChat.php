<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers;

use Generator;
use Throwable;
use DateTimeImmutable;
use Cortex\Support\Utils;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\AbstractLLM;
use Illuminate\Support\Arr;
use Cortex\LLM\Contracts\Tool;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Anthropic\Testing\ClientFake;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\LLM\Enums\FinishReason;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Anthropic\Contracts\ClientContract;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Anthropic\Responses\Messages\CreateResponse;
use Anthropic\Responses\Messages\StreamResponse;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use Anthropic\Responses\Messages\CreateResponseUsage;
use Cortex\LLM\Data\Messages\Content\DocumentContent;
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
        $content = $response->content[0];
        // $toolCalls = $content->toolCalls === [] ? null : new ToolCallCollection(
        //     collect($content->toolCalls)
        //         ->map(fn(CreateResponseToolCall $toolCall): ToolCall => new ToolCall(
        //             $toolCall->id,
        //             new FunctionCall(
        //                 $toolCall->function->name,
        //                 json_decode($toolCall->function->arguments, true, flags: JSON_THROW_ON_ERROR),
        //             ),
        //         ))
        //         ->values()
        //         ->all(),
        // );

        $usage = $this->mapUsage($response->usage);
        $finishReason = static::mapFinishReason($response->stop_reason ?? null);

        $generations = collect($response->content)
            ->map(fn(CreateResponseContent $content): ChatGeneration => new ChatGeneration(
                message: new AssistantMessage(
                    content: $content->text,
                    // toolCalls: $toolCalls,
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
            ))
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

            /** @var \Anthropic\Responses\Messages\CreateStreamedResponse $chunk */
            foreach ($response as $chunk) {
                // Grab the usage if available
                $usage = $chunk->usage !== null
                    ? $this->mapUsage($chunk->usage)
                    : null;

                // dump($chunk);

                // There may not be a choice, when for example the usage is returned at the end of the stream.
                // if ($chunk->choices !== []) {
                //     // we only handle a single choice for now when streaming
                //     $choice = $chunk->choices[0];
                //     $contentSoFar .= $choice->delta->content;

                //     // Track tool calls across chunks
                //     foreach ($choice->delta->toolCalls as $toolCall) {
                //         // If this chunk has an ID and name, it's the start of a new tool call
                //         if ($toolCall->id !== null && $toolCall->function->name !== null) {
                //             $toolCallsSoFar[] = [
                //                 'id' => $toolCall->id,
                //                 'function' => [
                //                     'name' => $toolCall->function->name,
                //                     'arguments' => $toolCall->function->arguments,
                //                 ],
                //             ];
                //         }
                //         // If it has arguments, it belongs to the last tool call
                //         elseif ($toolCall->function->arguments !== '' && $toolCallsSoFar !== []) {
                //             $lastIndex = count($toolCallsSoFar) - 1;
                //             $toolCallsSoFar[$lastIndex]['function']['arguments'] .= $toolCall->function->arguments;
                //         }
                //     }

                //     $accumulatedToolCallsSoFar = $toolCallsSoFar === [] ? null : new ToolCallCollection(
                //         collect($toolCallsSoFar)
                //             ->map(function (array $toolCall): ToolCall {
                //                 try {
                //                     $arguments = (new JsonOutputParser())->parse($toolCall['function']['arguments']);
                //                 } catch (OutputParserException) {
                //                     $arguments = [];
                //                 }

                //                 return new ToolCall(
                //                     $toolCall['id'],
                //                     new FunctionCall(
                //                         $toolCall['function']['name'],
                //                         $arguments,
                //                     ),
                //                 );
                //             })
                //             ->values()
                //             ->all(),
                //     );
                // }

                // $content = $chunk->delta->type === 'text_delta' ? $chunk->delta->text : null;

                // $finishReason = static::mapFinishReason($choice->finishReason ?? null);
                // $isFinal = $finishReason !== null && $usage !== null;

                // $chunk = new ChatGenerationChunk(
                //     id: $chunk->id,
                //     message: new AssistantMessage(
                //         content: $choice->delta->content ?? null,
                //         toolCalls: $accumulatedToolCallsSoFar ?? null,
                //         metadata: new ResponseMetadata(
                //             id: $chunk->id,
                //             model: $this->model,
                //             provider: $this->modelProvider,
                //             finishReason: $finishReason,
                //             usage: $usage,
                //         ),
                //     ),
                //     index: $choice->index ?? 0,
                //     createdAt: DateTimeImmutable::createFromFormat('U', (string) $chunk->created),
                //     finishReason: $finishReason,
                //     usage: $usage,
                //     contentSoFar: $contentSoFar,
                //     isFinal: $isFinal,
                // );

                // $this->dispatchEvent(
                //     $chunk->isFinal
                //         ? new ChatModelEnd($chunk)
                //         : new ChatModelStream($chunk),
                // );

                yield $chunk;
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
                            $content instanceof ImageContent => [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => $content->urlOrBase64,
                                ],
                            ],
                            $content instanceof DocumentContent => [
                                'type' => 'document',
                                'document' => $content->data,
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
            $schema = $this->structuredOutputConfig->schema;
            $params['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => $this->structuredOutputConfig->name,
                    'description' => $this->structuredOutputConfig->description ?? $schema->getDescription(),
                    'schema' => $schema instanceof ObjectSchema
                        ? $schema->additionalProperties(false)->toArray()
                        : $schema,
                    'strict' => $this->structuredOutputConfig->strict,
                ],
            ];
        } elseif ($this->forceJsonOutput) {
            $params['response_format'] = [
                'type' => 'json_object',
            ];
        }

        if ($this->toolConfig !== null) {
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

            $params['tool_choice'] = match ($toolChoice) {
                ToolChoice::Required->value => 'any',
                default => $toolChoice,
            };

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
