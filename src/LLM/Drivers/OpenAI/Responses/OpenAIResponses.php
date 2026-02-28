<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\OpenAI\Responses;

use Throwable;
use Cortex\LLM\AbstractLLM;
use Cortex\SDK\OpenAI\OpenAI;
use Cortex\LLM\Contracts\Tool;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Saloon\Http\Faking\MockResponse;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Drivers\OpenAI\Responses\Concerns\MapsUsage;
use Cortex\LLM\Drivers\OpenAI\Responses\Concerns\MapsMessages;
use Cortex\LLM\Drivers\OpenAI\Responses\Concerns\MapsResponse;
use Cortex\LLM\Drivers\OpenAI\Responses\Concerns\MapsFinishReason;
use Cortex\LLM\Drivers\OpenAI\Responses\Concerns\MapsStreamResponse;

class OpenAIResponses extends AbstractLLM
{
    use MapsUsage;
    use MapsResponse;
    use MapsMessages;
    use MapsFinishReason;
    use MapsStreamResponse;

    public function __construct(
        protected readonly OpenAI $client,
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
            'input' => $this->mapMessagesForInput($messages),
        ]);

        $this->dispatchEvent(new ChatModelStart($this, $messages, $params));

        if ($this->streaming) {
            $params['stream'] = true;
        }

        try {
            $response = $this->streaming
                ? $this->client->responses()->stream($params)
                : $this->client->responses()->create($params);

            $result = $this->streaming
                ? $this->mapStreamResponse($response->dtoOrFail())
                : $this->mapResponse($response->dtoOrFail());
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
            $params['max_output_tokens'] = $this->maxTokens;
        }

        if ($this->temperature !== null) {
            $params['temperature'] = $this->temperature;
        }

        if ($this->structuredOutputConfig !== null) {
            $this->supportsFeatureOrFail(ModelFeature::StructuredOutput);

            $schema = $this->structuredOutputConfig->schema;
            $params['text']['format'] = [
                'type' => 'json_schema',
                'name' => $this->structuredOutputConfig->name,
                'description' => $this->structuredOutputConfig->description ?? $schema->getDescription(),
                'schema' => $schema->additionalProperties(false)->toArray(),
                'strict' => $this->structuredOutputConfig->strict,
            ];
        } elseif ($this->forceJsonOutput) {
            $params['text']['format'] = [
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
                    ...$tool->format(),
                ])
                ->toArray();
        }

        $allParams = [
            ...$params,
            ...$this->parameters,
            ...$additionalParameters,
        ];

        if ($this->modelProvider === ModelProvider::OpenAI) {
            if (array_key_exists('temperature', $allParams) && $allParams['temperature'] === null) {
                unset($allParams['temperature']);
            }

            if (array_key_exists('top_p', $allParams) && $allParams['top_p'] === null) {
                unset($allParams['top_p']);
            }
        }

        return $allParams;
    }

    public function getClient(): OpenAI
    {
        return $this->client;
    }

    /**
     * @param array<string, MockResponse> $responses
     */
    public static function fake(
        array $responses,
        ?string $model = null,
        ?ModelProvider $modelProvider = null,
    ): self {
        $client = OpenAI::fake($responses);

        return new self(
            $client,
            $model ?? 'gpt-4o',
            $modelProvider ?? ModelProvider::OpenAI,
        );
    }
}
