<?php

declare(strict_types=1);

namespace Cortex\LLM\Drivers;

use Override;
use Cortex\Support\Utils;
use Cortex\LLM\Data\Usage;
use Cortex\LLM\AbstractLLM;
use Illuminate\Support\Str;
use Cortex\Events\ChatModelEnd;
use Cortex\LLM\Data\ChatResult;
use Cortex\Events\ChatModelStart;
use Cortex\LLM\Contracts\Message;
use Cortex\Exceptions\LLMException;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\LLM\Data\ResponseMetadata;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\MessageCollection;

class FakeChat extends AbstractLLM
{
    protected int $currentGenerationIndex = 0;

    /**
     * @param array<int, \Cortex\LLM\Data\ChatGeneration|\Cortex\LLM\Data\ChatGenerationChunk> $generations
     */
    public function __construct(
        protected array $generations,
        protected bool $streaming = false,
        string $model = 'fake-model',
        ModelProvider $modelProvider = ModelProvider::OpenAI,
    ) {
        parent::__construct($model, $modelProvider);
    }

    /**
     * @return ChatResult|ChatStreamResult<ChatGenerationChunk>
     */
    public function invoke(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatResult|ChatStreamResult {
        $messages = Utils::toMessageCollection($messages)->withoutPlaceholders();

        $this->dispatchEvent(new ChatModelStart($this, $messages, $additionalParameters));

        $currentGeneration = $this->getNextGeneration();

        if ($this->streaming) {
            // TODO: Improve streaming
            return ChatStreamResult::fake($currentGeneration->message->content, $currentGeneration->message->toolCalls);
        }

        $usage = new Usage(
            promptTokens: 0,
            completionTokens: Str::wordCount($currentGeneration->message->toJson()),
        );

        $message = $currentGeneration->message->cloneWithMetadata(new ResponseMetadata(
            id: 'fake',
            model: 'fake',
            provider: ModelProvider::OpenAI,
            finishReason: $currentGeneration->finishReason,
            usage: $usage,
        ));

        $currentGeneration = $currentGeneration->cloneWithMessage($message);

        $result = new ChatResult($currentGeneration, $usage);

        $this->dispatchEvent(new ChatModelEnd($this, $result));

        return $result;
    }

    protected function getNextGeneration(): ChatGeneration|ChatGenerationChunk
    {
        if (! isset($this->generations[$this->currentGenerationIndex])) {
            throw new LLMException('No more generations available in the Fake LLM driver.');
        }

        /** @var \Cortex\LLM\Data\ChatGeneration|\Cortex\LLM\Data\ChatGenerationChunk $generation */
        $generation = $this->generations[$this->currentGenerationIndex];
        $this->currentGenerationIndex++;

        return $generation;
    }

    #[Override]
    public function supportsFeature(ModelFeature $feature): bool
    {
        return true;
    }

    public function provider(): self
    {
        return $this;
    }
}
