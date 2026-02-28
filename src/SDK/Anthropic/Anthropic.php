<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic;

use SensitiveParameter;
use Saloon\Http\Connector;
use Saloon\Http\Faking\MockClient;
use Saloon\Traits\Plugins\HasTimeout;
use Saloon\Http\Auth\HeaderAuthenticator;
use Illuminate\Contracts\Cache\Repository;
use Cortex\SDK\Anthropic\Resources\Messages;

class Anthropic extends Connector
{
    use HasTimeout;

    public function __construct(
        #[SensitiveParameter]
        protected string $apiKey,
        protected ?string $baseUri = null,
        protected ?string $version = null,
        protected ?Repository $cacheStore = null,
        protected ?int $cacheExpiryInSeconds = null,
        protected ?int $connectTimeout = 10,
        protected ?int $requestTimeout = 300,
    ) {}

    public function messages(): Messages
    {
        return new Messages(
            $this,
            $this->cacheStore,
            $this->cacheExpiryInSeconds,
        );
    }

    public function resolveBaseUrl(): string
    {
        return $this->baseUri ?? static::defaultBaseUri();
    }

    protected function defaultAuth(): HeaderAuthenticator
    {
        return new HeaderAuthenticator($this->apiKey, 'x-api-key');
    }

    protected function defaultHeaders(): array
    {
        return [
            'anthropic-version' => $this->version ?? static::defaultVersion(),
        ];
    }

    protected static function defaultBaseUri(): string
    {
        return 'https://api.anthropic.com/v1';
    }

    protected static function defaultVersion(): string
    {
        return '2023-06-01';
    }

    /**
     * @param array<array-key, \Saloon\Http\Faking\MockResponse> $responses
     */
    public static function fake(array $responses, ?string $apiKey = null): self
    {
        MockClient::global($responses);

        return new self($apiKey ?? 'test-api-key');
    }
}
