<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI;

use SensitiveParameter;
use Saloon\Http\Connector;
use Saloon\Http\Faking\MockClient;
use Saloon\Traits\Plugins\HasTimeout;
use Saloon\Http\Auth\TokenAuthenticator;
use Cortex\SDK\OpenAI\Resources\Responses;
use Illuminate\Contracts\Cache\Repository;

class OpenAI extends Connector
{
    use HasTimeout;

    public function __construct(
        #[SensitiveParameter]
        protected string $apiKey,
        protected ?string $baseUri = null,
        protected ?string $organization = null,
        protected ?string $project = null,
        protected ?Repository $cacheStore = null,
        protected ?int $cacheExpiryInSeconds = null,
        protected ?int $connectTimeout = 10,
        protected ?int $requestTimeout = 300,
    ) {}

    public function responses(): Responses
    {
        return new Responses(
            $this,
            $this->cacheStore,
            $this->cacheExpiryInSeconds,
        );
    }

    public function resolveBaseUrl(): string
    {
        return $this->baseUri ?? static::defaultBaseUri();
    }

    protected function defaultAuth(): TokenAuthenticator
    {
        return new TokenAuthenticator($this->apiKey);
    }

    protected function defaultHeaders(): array
    {
        $headers = [];

        if ($this->organization) {
            $headers['OpenAI-Organization'] = $this->organization;
        }

        if ($this->project) {
            $headers['OpenAI-Project'] = $this->project;
        }

        return $headers;
    }

    protected static function defaultBaseUri(): string
    {
        return 'https://api.openai.com/v1';
    }

    /**
     * @param array<array-key, \Saloon\Http\Faking\MockResponse> $responses
     */
    public static function fake(array $responses, ?string $apiKey = null, ?string $baseUri = null): self
    {
        MockClient::global($responses);

        return new self($apiKey ?? 'test-api-key', $baseUri);
    }
}
