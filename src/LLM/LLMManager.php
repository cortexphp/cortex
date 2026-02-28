<?php

declare(strict_types=1);

namespace Cortex\LLM;

use OpenAI;
use Override;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Cortex\LLM\Contracts\LLM;
use InvalidArgumentException;
use Cortex\LLM\Enums\LLMDriver;
use Illuminate\Support\Manager;
use Illuminate\Cache\Repository;
use Cortex\SDK\Anthropic\Anthropic;
use OpenAI\Contracts\ClientContract;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\SDK\OpenAI\OpenAI as OpenAISDK;
use Cortex\LLM\Drivers\OpenAI\Chat\OpenAIChat;
use Cortex\LLM\Drivers\Anthropic\AnthropicChat;
use Cortex\Support\IlluminateEventDispatcherBridge;
use Cortex\LLM\Drivers\OpenAI\Responses\OpenAIResponses;

class LLMManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cortex.llm.default');
    }

    /**
     * Get the LLM provider for the optionally given name.
     *
     * @throws \InvalidArgumentException
     */
    public function provider(?string $name = null): LLM
    {
        return $this->driver($name);
    }

    /**
     * Override the driver method to always return a cloned instance.
     * This ensures that each consumer gets its own independent LLM instance
     * and prevents mutations from affecting other consumers.
     *
     * @param string|null $driver
     *
     * @throws \InvalidArgumentException
     */
    #[Override]
    public function driver($driver = null): LLM // @pest-ignore-type
    {
        /** @var LLM $instance */
        $instance = parent::driver($driver);

        return clone $instance;
    }

    /**
     * @param string $driver This is actually the name of the LLM provider.
     *
     * @throws \InvalidArgumentException
     */
    #[Override]
    protected function createDriver($driver): LLM // @pest-ignore-type
    {
        $name = $driver;
        $config = $this->config->get('cortex.llm.' . $name, []);
        $driver = $config['driver'];

        $driver = $driver instanceof LLMDriver
            ? $driver->value
            : $driver;

        if ($driver === 'cache') {
            throw new InvalidArgumentException('Invalid driver - cache keyword is reserved for internal use.');
        }

        if (isset($this->customCreators[$driver])) {
            return $this->callCustomCreator($config);
        }

        $method = 'create' . Str::studly($driver) . 'Driver';

        if (method_exists($this, $method)) {
            return $this->{$method}($config, $name);
        }

        throw new InvalidArgumentException(sprintf('Driver [%s] not supported.', $driver));
    }

    /**
     * Create an OpenAI Chat LLM driver instance.
     *
     * @param array{default_model?: string, model_provider?: string, default_parameters: array<string, mixed>, options: array{api_key?: string, organization?: string, base_uri?: string, headers?: array<string, string>, query_params?: array<string, string>}} $config
     */
    public function createOpenAIChatDriver(array $config, string $name): OpenAIChat
    {
        $driver = new OpenAIChat(
            $this->buildOpenAIClient($config),
            $config['default_model'],
            $this->getModelProviderFromConfig($config, $name),
            $this->config->get('cortex.model_info.ignore_features', false),
        );

        $driver->withParameters(Arr::get($config, 'default_parameters', []));
        $driver->setEventDispatcher(new IlluminateEventDispatcherBridge($this->container->make('events')));

        return $driver;
    }

    /**
     * Create an OpenAI Responses LLM driver instance.
     *
     * @param array{default_model?: string, model_provider?: string, default_parameters: array<string, mixed>, options: array{api_key?: string, organization?: string, base_uri?: string, headers?: array<string, string>, query_params?: array<string, string>}} $config
     */
    public function createOpenAIResponsesDriver(array $config, string $name): OpenAIResponses
    {
        $cacheEnabled = (bool) Arr::get($config, 'options.cache_enabled', false);
        $cacheStore = $cacheEnabled
            ? $this->getCacheStore()
            : null;

        $client = new OpenAISDK(
            apiKey: Arr::get($config, 'options.api_key') ?? '',
            baseUri: Arr::get($config, 'options.base_uri'),
            organization: Arr::get($config, 'options.organization'),
            project: Arr::get($config, 'options.project'),
            cacheStore: $cacheStore,
            cacheExpiryInSeconds: Arr::get($config, 'options.cache_ttl', 3600),
            connectTimeout: Arr::get($config, 'options.connect_timeout', 10),
            requestTimeout: Arr::get($config, 'options.request_timeout', 300),
        );

        // $driver = new OpenAIResponses(
        //     $this->buildOpenAIClient($config),
        //     $config['default_model'],
        //     $this->getModelProviderFromConfig($config, $name),
        //     $this->config->get('cortex.model_info.ignore_features', false),
        // );

        $driver = new OpenAIResponses(
            $client,
            $config['default_model'],
            $this->getModelProviderFromConfig($config, $name),
            $this->config->get('cortex.model_info.ignore_features', false),
        );

        $driver->withParameters(Arr::get($config, 'default_parameters', []));
        $driver->setEventDispatcher(new IlluminateEventDispatcherBridge($this->container->make('events')));

        return $driver;
    }

    /**
     * Create an Anthropic LLM driver instance.
     *
     * @param array{default_model?: string, model_provider?: string, default_parameters: array<string, mixed>, options: array{api_key?: string, organization?: string, base_uri?: string, headers?: array<string, string>, query_params?: array<string, string>}} $config
     */
    public function createAnthropicDriver(array $config, string $name): AnthropicChat
    {
        $cacheEnabled = (bool) Arr::get($config, 'options.cache_enabled', false);
        $cacheStore = $cacheEnabled
            ? $this->getCacheStore()
            : null;

        $client = new Anthropic(
            apiKey: Arr::get($config, 'options.api_key') ?? '',
            baseUri: Arr::get($config, 'options.base_uri'),
            version: Arr::get($config, 'options.version'),
            cacheStore: $cacheStore,
            cacheExpiryInSeconds: Arr::get($config, 'options.cache_ttl', 3600),
            connectTimeout: Arr::get($config, 'options.connect_timeout', 10),
            requestTimeout: Arr::get($config, 'options.request_timeout', 300),
        );

        if (! isset($config['default_model'])) {
            throw new InvalidArgumentException('default_model is required.');
        }

        $driver = new AnthropicChat(
            $client,
            $config['default_model'],
            $this->getModelProviderFromConfig($config, $name),
            $this->config->get('cortex.model_info.ignore_features', false),
        );

        $driver->withParameters(
            array_filter(Arr::get($config, 'default_parameters', []), fn(mixed $value): bool => $value !== null),
        );
        $driver->setEventDispatcher(new IlluminateEventDispatcherBridge($this->container->make('events')));

        $driver->withCaching($cacheEnabled);

        return $driver;
    }

    /**
     * @param array{options: array{api_key?: string, organization?: string, base_uri?: string, headers?: array<string, string>, query_params?: array<string, string>}} $config
     */
    protected function buildOpenAIClient(array $config): ClientContract
    {
        $client = OpenAI::factory()->withApiKey(Arr::get($config, 'options.api_key') ?? '');

        if ($organization = Arr::get($config, 'options.organization')) {
            $client->withOrganization($organization);
        }

        if ($project = Arr::get($config, 'options.project')) {
            $client->withProject($project);
        }

        if ($baseUri = Arr::get($config, 'options.base_uri')) {
            $client->withBaseUri($baseUri);
        }

        foreach (Arr::get($config, 'options.headers', []) as $key => $value) {
            $client->withHttpHeader($key, $value);
        }

        foreach (Arr::get($config, 'options.query_params', []) as $key => $value) {
            $client->withQueryParam($key, $value);
        }

        return $client->make();
    }

    /**
     * @param array{model_provider?: string} $config
     *
     * @throws \InvalidArgumentException
     */
    protected function getModelProviderFromConfig(array $config, string $name): ModelProvider
    {
        $modelProvider = $config['model_provider']
            ?? ModelProvider::tryFrom($name)
            ?? ModelProvider::Custom;

        if (! $modelProvider instanceof ModelProvider) {
            throw new InvalidArgumentException('model_provider is required.');
        }

        return $modelProvider;
    }

    protected function getCacheStore(): ?Repository
    {
        return $this->container->make('cache')->store($this->config->get('cortex.llm.cache.store'));
    }
}
