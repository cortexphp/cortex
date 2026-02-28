<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\PendingRequest;
use Saloon\Contracts\Body\HasBody;
use Saloon\Traits\Body\HasJsonBody;
use Illuminate\Support\Facades\Cache;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Traits\HasCaching;
use Illuminate\Contracts\Cache\Repository;
use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\Http\Response as SaloonResponse;
use Cortex\SDK\OpenAI\Data\Responses\Response;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;
use Cortex\SDK\OpenAI\Data\Responses\ResponseStream;

class CreateResponse extends Request implements HasBody, Cacheable
{
    use HasCaching;
    use HasJsonBody;

    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        protected array $parameters,
        protected ?Repository $cacheStore = null,
        protected ?int $cacheExpiryInSeconds = null,
    ) {}

    protected Method $method = Method::POST;

    public function resolveEndpoint(): string
    {
        return '/responses';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return $this->parameters;
    }

    protected function defaultConfig(): array
    {
        return [
            'stream' => $this->parameters['stream'] ?? false,
        ];
    }

    public function createDtoFromResponse(SaloonResponse $response): Response|ResponseStream
    {
        return $this->parameters['stream'] ?? false
            ? ResponseStream::fromResponse($response)
            : Response::fromResponse($response);
    }

    public function resolveCacheDriver(): Driver
    {
        return new LaravelCacheDriver($this->cacheStore ?? Cache::store());
    }

    public function cacheExpiryInSeconds(): int
    {
        return $this->cacheExpiryInSeconds ?? 3600;
    }

    /**
     * @return array<\Saloon\Enums\Method>
     */
    protected function getCacheableMethods(): array
    {
        return [$this->method];
    }

    protected function cacheKey(PendingRequest $pendingRequest): ?string
    {
        $className = $pendingRequest->getRequest()::class;
        $requestUrl = $pendingRequest->getUrl();
        $query = $pendingRequest->query()->all();
        $headers = $pendingRequest->headers()->all();
        $body = $pendingRequest->body()->all();

        return hash(
            'sha256',
            json_encode([
                'className' => $className,
                'requestUrl' => $requestUrl,
                'query' => $query,
                'headers' => $headers,
                'body' => $body,
            ], JSON_THROW_ON_ERROR),
        );
    }
}
