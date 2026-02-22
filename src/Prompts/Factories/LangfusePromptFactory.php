<?php

declare(strict_types=1);

namespace Cortex\Prompts\Factories;

use Closure;
use JsonException;
use SensitiveParameter;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\Message;
use Psr\SimpleCache\CacheInterface;
use Psr\Http\Client\ClientInterface;
use Cortex\Exceptions\PromptException;
use Cortex\Prompts\Data\PromptMetadata;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Contracts\PromptFactory;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Builders\TextPromptBuilder;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Support\Traits\DiscoversPsrImplementations;

/**
 * @link https://langfuse.com/docs/prompts/get-started
 *
 * @phpstan-type LangfuseChatMessage array{
 *     type: 'chatmessage',
 *     role: string,
 *     content: string
 * }
 * @phpstan-type LangfusePlaceholderMessage array{
 *     type: 'placeholder',
 *     name: string
 * }
 * @phpstan-type LangfuseMessageWithPlaceholders LangfuseChatMessage|LangfusePlaceholderMessage
 * @phpstan-type LangfuseChatPrompt array{
 *     type: 'chat',
 *     prompt: array<LangfuseMessageWithPlaceholders>,
 *     name: string,
 *     version: int,
 *     config: array<string, mixed>,
 *     labels: array<string>,
 *     tags: array<string>,
 *     commitMessage?: string|null,
 *     resolutionGraph?: object|null
 * }
 * @phpstan-type LangfuseTextPrompt array{
 *     type: 'text',
 *     prompt: string,
 *     name: string,
 *     version: int,
 *     config: array<string, mixed>,
 *     labels: array<string>,
 *     tags: array<string>,
 *     commitMessage?: string|null,
 *     resolutionGraph?: object|null
 * }
 * @phpstan-type LangfusePromptResponse LangfuseChatPrompt|LangfuseTextPrompt
 */
class LangfusePromptFactory implements PromptFactory
{
    use DiscoversPsrImplementations;

    /**
     * @param \Closure(array<string, mixed>): \Cortex\Prompts\Data\PromptMetadata $metadataResolver
     */
    public function __construct(
        #[SensitiveParameter]
        protected string $username,
        #[SensitiveParameter]
        protected string $password,
        protected string $baseUrl = 'https://cloud.langfuse.com',
        protected ?Closure $metadataResolver = null,
        protected ?ClientInterface $httpClient = null,
        protected ?CacheInterface $cache = null,
        protected int $cacheTtl = 3600,
    ) {}

    /**
     * @param array{version?: int, label?: string} $options
     */
    public function make(string $name, array $options = []): PromptTemplate
    {
        $data = $this->getResponseContent($name, $options);

        $builder = match ($data['type']) {
            'chat' => $this->buildChatPrompt($data),
            'text' => $this->buildTextPrompt($data), // @phpstan-ignore match.alwaysTrue
            default => throw new PromptException('Unsupported prompt type: ' . $data['type']),
        };

        $metadataResolver = $this->metadataResolver ?? static::defaultMetadataResolver();

        $builder->setMetadata($metadataResolver($data['config']));

        return $builder->build();
    }

    /**
     * @param \Closure(array<string, mixed>): \Cortex\Prompts\Data\PromptMetadata $resolver
     */
    public function resolveMetadataUsing(Closure $resolver): self
    {
        $this->metadataResolver = $resolver;

        return $this;
    }

    /**
     * @param LangfuseChatPrompt $data
     */
    protected function buildChatPrompt(array $data): ChatPromptBuilder
    {
        $builder = new ChatPromptBuilder();
        $messages = array_map(function (array $message): Message|MessagePlaceholder {
            return match ($message['type']) {
                'chatmessage' => match ($message['role']) {
                    'user' => new UserMessage($message['content']),
                    'assistant' => new AssistantMessage($message['content']),
                    'system' => new SystemMessage($message['content']),
                    default => throw new PromptException('Unsupported message role: ' . $message['role']),
                },
                'placeholder' => new MessagePlaceholder($message['name']), // @phpstan-ignore match.alwaysTrue
                default => throw new PromptException('Unsupported message type: ' . $message['type']),
            };
        }, $data['prompt']);

        return $builder->messages($messages);
    }

    /**
     * @param LangfuseTextPrompt $data
     */
    protected function buildTextPrompt(array $data): TextPromptBuilder
    {
        $builder = new TextPromptBuilder();

        return $builder->text($data['prompt']);
    }

    /**
     * @param array{version?: int, label?: string} $options
     *
     * @return LangfusePromptResponse
     */
    protected function getResponseContent(string $name, array $options = []): array
    {
        $params = [];

        if (isset($options['version'])) {
            $params['version'] = $options['version'];
        }

        if (isset($options['label'])) {
            $params['label'] = $options['label'];
        }

        $uri = sprintf('%s/api/public/v2/prompts/%s', $this->baseUrl, $name);

        if ($params !== []) {
            $uri .= '?' . http_build_query($params);
        }

        $cache = $this->cache ?? $this->discoverCache();

        if ($cache !== null) {
            $cacheKey = 'cortex.prompts.langfuse.' . hash('sha256', $uri);

            $result = $cache->get($cacheKey);

            if ($result !== null) {
                return $result;
            }
        }

        $client = $this->httpClient ?? $this->discoverHttpClientOrFail();

        $response = $client->sendRequest(
            $this->discoverHttpRequestFactoryOrFail()
                ->createRequest('GET', $uri)
                ->withHeader(
                    'Authorization',
                    sprintf('Basic %s', base64_encode($this->username . ':' . $this->password)),
                ),
        );

        try {
            $result = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new PromptException('Invalid JSON response from Langfuse: ' . $e->getMessage(), $e->getCode(), $e);
        }

        if ($cache !== null) {
            $cache->set($cacheKey, $result, $this->cacheTtl);
        }

        return $result;
    }

    /**
     * @return \Closure(array<string, mixed>): \Cortex\Prompts\Data\PromptMetadata
     */
    protected static function defaultMetadataResolver(): Closure
    {
        return function (array $config): PromptMetadata {
            $structuredOutput = $config['structured_output'] ?? null;

            if (is_string($structuredOutput) || is_array($structuredOutput)) {
                $structuredOutput = Schema::fromJson($structuredOutput);
            }

            $structuredOutputMode = StructuredOutputMode::tryFrom($config['structured_output_mode'] ?? '');

            return new PromptMetadata(
                $config['provider'] ?? null,
                $config['model'] ?? null,
                $config['parameters'] ?? [],
                $config['tools'] ?? [],
                $structuredOutput,
                $structuredOutputMode ?? StructuredOutputMode::Auto,
                $config['additional'] ?? [],
            );
        };
    }
}
