<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Chat;

use Throwable;
use Cortex\LLM\AbstractLLM;
use Cortex\LLM\Contracts\Tool;
use OpenAI\Testing\ClientFake;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use OpenAI\Contracts\ClientContract;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Drivers\OpenAI\Chat\Concerns\MapsUsage;
use Cortex\LLM\Drivers\OpenAI\Chat\Concerns\MapsMessages;
use Cortex\LLM\Drivers\OpenAI\Chat\Concerns\MapsResponse;
use Cortex\LLM\Drivers\OpenAI\Chat\Concerns\MapsToolCalls;
use Cortex\LLM\Drivers\OpenAI\Chat\Concerns\MapsFinishReason;
use Cortex\LLM\Drivers\OpenAI\Chat\Concerns\MapsStreamResponse;
use OpenAI\Testing\Responses\Fixtures\Chat\CreateResponseFixture;

class OpenAIChat extends AbstractLLM
{
    use MapsUsage;
    use MapsResponse;
    use MapsMessages;
    use MapsToolCalls;
    use MapsFinishReason;
    use MapsStreamResponse;

    public function __construct(
        protected readonly ClientContract $client,
        protected string $model,
        protected ModelProvider $modelProvider = ModelProvider::OpenAI,
        protected bool $ignoreModelFeatures = false,
    ) {
        parent::__construct($model, $modelProvider, $ignoreModelFeatures);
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

        $this->dispatchEvent(new ChatModelStart($this, $messages, $params));

        try {
            $result = $this->streaming
                ? $this->mapStreamResponse($this->client->chat()->createStreamed($params))
                : $this->mapResponse($this->client->chat()->create($params));
        } catch (Throwable $e) {
            $this->dispatchEvent(new ChatModelError($this, $params, $e));

            throw $e;
        }

        if (! $this->streaming) {
            $this->dispatchEvent(new ChatModelEnd($this, $result));
        }

        return $result;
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

        if ($this->maxTokens !== null) {
            $params['max_tokens'] = $this->maxTokens;
        }

        if ($this->temperature !== null) {
            $params['temperature'] = $this->temperature;
        }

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
