<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic;

use Throwable;
use Cortex\LLM\AbstractLLM;
use Illuminate\Support\Arr;
use Cortex\LLM\Contracts\Tool;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Enums\MessageRole;
use Cortex\Exceptions\LLMException;
use Cortex\SDK\Anthropic\Anthropic;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsUsage;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsResponse;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsFinishReason;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapStreamResponse;

class AnthropicChat extends AbstractLLM
{
    use MapsUsage;
    use MapsResponse;
    use MapsFinishReason;
    use MapStreamResponse;

    public function __construct(
        protected readonly Anthropic $client,
        protected string $model,
        protected ModelProvider $modelProvider = ModelProvider::Anthropic,
        protected bool $ignoreModelFeatures = false,
    ) {
        parent::__construct($model, $modelProvider, $ignoreModelFeatures);
    }

    public function invoke(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatResult|ChatStreamResult {
        $messages = $this->resolveMessages($messages);

        $systemMessages = $messages->filter(
            fn(Message $message): bool => $message instanceof SystemMessage,
        );

        $nonSystemMessages = $messages->reject(
            fn(Message $message): bool => $message instanceof SystemMessage,
        );

        if ($systemMessages->count() > 1) {
            throw new LLMException('Only one system message is supported.');
        }

        $params = $this->buildParams([
            ...$additionalParameters,
            'messages' => static::mapMessagesForInput($nonSystemMessages),
        ]);

        /** @var \Cortex\LLM\Data\Messages\SystemMessage|null $systemMessage */
        $systemMessage = $systemMessages->first();

        if ($systemMessage !== null) {
            $params['system'] = $systemMessage->text();
        }

        $this->dispatchEvent(new ChatModelStart($this, $messages, $params));

        try {
            return $this->streaming
                ? $this->mapStreamResponse($this->client->messages()->stream($params))
                : $this->mapResponse($this->client->messages()->create($params));
        } catch (Throwable $e) {
            $this->dispatchEvent(new ChatModelError($this, $params, $e));

            throw $e;
        }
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

    /**
     * @param array<string, mixed> $responses
     */
    public static function fake(
        array $responses,
        ?string $apiKey = null,
        ?string $model = null,
        ?ModelProvider $modelProvider = null,
    ): self {
        $client = Anthropic::fake($responses, $apiKey);

        return new self(
            $client,
            $model ?? 'claude-4-5-sonnet-20250926',
            $modelProvider ?? ModelProvider::Anthropic,
        );
    }
}
