<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers\Anthropic;

use Throwable;
use Cortex\LLM\AbstractLLM;
use Cortex\LLM\Contracts\Tool;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Events\ChatModelError;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\Exceptions\LLMException;
use Cortex\SDK\Anthropic\Anthropic;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsUsage;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsMessages;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsResponse;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapsFinishReason;
use Cortex\LLM\Drivers\Anthropic\Concerns\MapStreamResponse;

class AnthropicChat extends AbstractLLM
{
    use MapsUsage;
    use MapsMessages;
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

        /** @var \Illuminate\Support\Collection<int, SystemMessage> $systemMessages */
        $systemMessages = $messages->filter(
            fn(Message $message): bool => $message instanceof SystemMessage,
        );

        $nonSystemMessages = $messages->reject(
            fn(Message $message): bool => $message instanceof SystemMessage,
        );

        $params = $this->buildParams([
            ...$additionalParameters,
            'messages' => $this->mapMessagesForInput($nonSystemMessages),
        ]);

        // Anthropic only supports a single system message, so concatenate multiple if they exist
        if ($systemMessages->isNotEmpty()) {
            $params['system'] = $systemMessages
                ->map(fn(SystemMessage $message): string => $message->text())
                ->filter()
                ->implode("\n\n");
        }

        $this->dispatchEvent(new ChatModelStart($this, $messages, $params));

        if ($this->streaming) {
            $params['stream'] = true;
        }

        try {
            $response = $this->client->messages()->create(
                parameters: $params,
                cacheEnabled: $this->useCache,
            );

            $isCached = $response->isCached();

            return $this->streaming
                ? $this->mapStreamResponse($response->dtoOrFail(), $isCached)
                : $this->mapResponse($response->dtoOrFail(), $isCached);
        } catch (Throwable $e) {
            $this->dispatchEvent(new ChatModelError($this, $params, $e));

            throw $e;
        }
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
            $this->structuredOutputMode = StructuredOutputMode::Tool;

            $params['output_format'] = [
                'type' => 'json_schema',
                'schema' => $this->structuredOutputConfig->schema->additionalProperties(false)->toArray(),
            ];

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

        $finalParams = [
            ...$params,
            ...$this->parameters,
            ...$additionalParameters,
        ];

        if (! isset($finalParams['max_tokens'])) {
            throw new LLMException('`max_tokens` parameter is required for Anthropic.');
        }

        if ($this->structuredOutputConfig !== null) {
            $finalParams['betas'] ??= [];
            $finalParams['betas'][] = 'structured-outputs-2025-11-13';
        }

        return $finalParams;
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

        $instance = new self(
            $client,
            $model ?? 'claude-4-5-sonnet-20250926',
            $modelProvider ?? ModelProvider::Anthropic,
        );

        // Set a default max_tokens for testing
        $instance->withMaxTokens(8096);

        return $instance;
    }
}
