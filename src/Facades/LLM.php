<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Cortex\LLM\Drivers\FakeChat;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Cortex\LLM\Contracts\LLM provider(?string $name = null)
 * @method static \Cortex\LLM\Contracts\LLM driver(?string $driver = null)
 * @method static \Cortex\LLM\Contracts\LLM invoke(\Cortex\LLM\Data\Messages\MessageCollection|\Cortex\LLM\Contracts\Message|array<int, \Cortex\LLM\Contracts\Message> $messages, array<string, mixed> $additionalParameters = [])
 * @method static \Cortex\LLM\Contracts\LLM withModel(string $model)
 * @method static \Cortex\LLM\Contracts\LLM withTemperature(float $temperature)
 * @method static \Cortex\LLM\Contracts\LLM withMaxTokens(int $maxTokens)
 * @method static \Cortex\LLM\Contracts\LLM withTools(array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools, string $toolChoice = 'auto')
 * @method static \Cortex\LLM\Contracts\LLM withStructuredOutput(\Cortex\JsonSchema\Types\ObjectSchema|string $output, ?string $name = null, ?string $description = null, bool $strict = true, \Cortex\Tasks\Enums\StructuredOutputMode $outputMode = \Cortex\Tasks\Enums\StructuredOutputMode::Auto)
 * @method static \Cortex\LLM\Contracts\LLM supportsFeature(\Cortex\ModelInfo\Enums\ModelFeature $feature)
 * @method static \Cortex\LLM\Contracts\LLM withStreaming(bool $streaming = true)
 * @method static \Cortex\LLM\Contracts\LLM withCaching(bool $useCache = true)
 * @method static \Cortex\LLM\Contracts\LLM withOutputParser(\Cortex\Contracts\OutputParser $outputParser)
 * @method static \Cortex\LLM\Contracts\LLM withModelInfo(\Cortex\ModelInfo\Data\ModelInfo $modelInfo)
 * @method static \Cortex\LLM\Contracts\LLM withFeatures(\Cortex\ModelInfo\Enums\ModelFeature ...$features)
 * @method static \Cortex\LLM\Contracts\LLM addFeature(\Cortex\ModelInfo\Enums\ModelFeature $feature)
 * @method static \Cortex\LLM\Contracts\LLM getModelInfo(): ?\Cortex\ModelInfo\Data\ModelInfo
 * @method static \Cortex\LLM\Contracts\LLM getModelProvider(): \Cortex\ModelInfo\Enums\ModelProvider
 * @method static \Cortex\LLM\Contracts\LLM getModel(): string
 * @method static \Cortex\LLM\Contracts\LLM getFeatures(): array<int, \Cortex\ModelInfo\Enums\ModelFeature>
 * @method static string getDefaultDriver()
 *
 * @see \Cortex\LLM\LLMManager
 */
class LLM extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cortex.llm';
    }

    /**
     * @param array<int, \Cortex\LLM\Data\ChatGeneration|\Cortex\LLM\Data\ChatGenerationChunk> $generations
     */
    public static function fake(array $generations = []): FakeChat
    {
        $fake = new FakeChat($generations);

        self::swap($fake);

        return $fake;
    }
}
