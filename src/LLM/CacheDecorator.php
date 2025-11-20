<?php

declare(strict_types=1);

namespace Cortex\LLM;

use Closure;
use Cortex\Pipeline;
use Cortex\LLM\Contracts\LLM;
use Cortex\Contracts\Pipeable;
use Cortex\LLM\Contracts\Tool;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\LLM\Contracts\Message;
use Cortex\Pipeline\RuntimeConfig;
use Psr\SimpleCache\CacheInterface;
use Cortex\ModelInfo\Data\ModelInfo;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\ModelInfo\Enums\ModelFeature;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Support\Traits\DiscoversPsrImplementations;

class CacheDecorator implements LLM
{
    use DiscoversPsrImplementations;

    /**
     * @param int $ttl The number of seconds to cache the response for.
     */
    public function __construct(
        protected LLM $llm,
        protected ?CacheInterface $cache = null,
        protected int $ttl = 3600,
    ) {
        $this->cache = $cache ?? $this->discoverCache();
    }

    public function invoke(
        MessageCollection|Message|array|string $messages,
        array $additionalParameters = [],
    ): ChatResult|ChatStreamResult {
        // Caching not supported for streaming responses
        if ($this->llm->isStreaming() || ! $this->llm->shouldCache()) {
            return $this->llm->invoke($messages, $additionalParameters);
        }

        $cacheKey = $this->cacheKey($messages, $additionalParameters);

        if ($this->cache->has($cacheKey)) {
            return $this->cache->get($cacheKey);
        }

        $result = $this->llm->invoke($messages, $additionalParameters);

        $this->cache->set($cacheKey, $result, $this->ttl);

        return $result;
    }

    /**
     * @param MessageCollection|Message|array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<array-key, mixed> $additionalParameters
     */
    protected function cacheKey(MessageCollection|Message|array $messages, array $additionalParameters = []): string
    {
        return vsprintf('%s:%s:%s', [
            'cortex',
            $this->llm::class,
            hash('sha256', json_encode([$messages, $additionalParameters], JSON_THROW_ON_ERROR), true),
        ]);
    }

    public function withTools(array $tools, ToolChoice|string $toolChoice = ToolChoice::Auto): static
    {
        $this->llm = $this->llm->withTools($tools, $toolChoice);

        return $this;
    }

    public function addTool(Tool|Closure|string $tool, ToolChoice|string $toolChoice = ToolChoice::Auto): static
    {
        $this->llm = $this->llm->addTool($tool, $toolChoice);

        return $this;
    }

    public function withStructuredOutput(
        ObjectSchema|string $output,
        ?string $name = null,
        ?string $description = null,
        bool $strict = true,
        StructuredOutputMode $outputMode = StructuredOutputMode::Auto,
    ): static {
        $this->llm = $this->llm->withStructuredOutput($output, $name, $description, $strict, $outputMode);

        return $this;
    }

    public function forceJsonOutput(): static
    {
        $this->llm = $this->llm->forceJsonOutput();

        return $this;
    }

    public function supportsFeature(ModelFeature $feature): bool
    {
        return $this->llm->supportsFeature($feature);
    }

    public function ignoreFeatures(bool $ignoreModelFeatures = true): static
    {
        $this->llm = $this->llm->ignoreFeatures($ignoreModelFeatures);

        return $this;
    }

    public function shouldParseOutput(bool $shouldParseOutput = true): static
    {
        $this->llm = $this->llm->shouldParseOutput($shouldParseOutput);

        return $this;
    }

    public function withModel(string $model): static
    {
        $this->llm = $this->llm->withModel($model);

        return $this;
    }

    public function withTemperature(float $temperature): static
    {
        $this->llm = $this->llm->withTemperature($temperature);

        return $this;
    }

    public function withMaxTokens(int $maxTokens): static
    {
        $this->llm = $this->llm->withMaxTokens($maxTokens);

        return $this;
    }

    public function withStreaming(bool $streaming = true): static
    {
        $this->llm = $this->llm->withStreaming($streaming);

        return $this;
    }

    public function withCaching(bool $useCache = true): static
    {
        $this->llm = $this->llm->withCaching($useCache);

        return $this;
    }

    public function withParameters(array $parameters): static
    {
        $this->llm = $this->llm->withParameters($parameters);

        return $this;
    }

    public function isStreaming(): bool
    {
        return $this->llm->isStreaming();
    }

    public function shouldCache(): bool
    {
        return $this->llm->shouldCache();
    }

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->llm->handlePipeable($payload, $config, $next);
    }

    public function pipe(Pipeable|Closure $next): Pipeline
    {
        return $this->llm->pipe($next);
    }

    public function withFeatures(ModelFeature ...$features): static
    {
        $this->llm = $this->llm->withFeatures(...$features);

        return $this;
    }

    public function addFeature(ModelFeature $feature): static
    {
        $this->llm = $this->llm->addFeature($feature);

        return $this;
    }

    public function withModelInfo(ModelInfo $modelInfo): static
    {
        $this->llm = $this->llm->withModelInfo($modelInfo);

        return $this;
    }

    public function getFeatures(): array
    {
        return $this->llm->getFeatures();
    }

    public function getModel(): string
    {
        return $this->llm->getModel();
    }

    public function getModelProvider(): ModelProvider
    {
        return $this->llm->getModelProvider();
    }

    public function getModelInfo(): ?ModelInfo
    {
        return $this->llm->getModelInfo();
    }

    public function includeRaw(bool $includeRaw = true): static
    {
        $this->llm = $this->llm->includeRaw($includeRaw);

        return $this;
    }

    public function onStart(Closure $callback): static
    {
        $this->llm = $this->llm->onStart($callback);

        return $this;
    }

    public function onEnd(Closure $callback): static
    {
        $this->llm = $this->llm->onEnd($callback);

        return $this;
    }

    public function onError(Closure $callback): static
    {
        $this->llm = $this->llm->onError($callback);

        return $this;
    }

    public function onStream(Closure $callback): static
    {
        $this->llm = $this->llm->onStream($callback);

        return $this;
    }

    public function onStreamEnd(Closure $callback): static
    {
        $this->llm = $this->llm->onStreamEnd($callback);

        return $this;
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->llm->{$name}(...$arguments);
    }

    public function __get(string $name): mixed
    {
        return $this->llm->{$name};
    }

    public function __set(string $name, mixed $value): void
    {
        $this->llm->{$name} = $value;
    }

    public function __isset(string $name): bool
    {
        return isset($this->llm->{$name});
    }
}
