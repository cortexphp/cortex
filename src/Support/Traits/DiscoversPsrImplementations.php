<?php

declare(strict_types=1);

namespace Cortex\Support\Traits;

use RuntimeException;
use PsrDiscovery\Discover;
use Psr\SimpleCache\CacheInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

trait DiscoversPsrImplementations
{
    protected function discoverHttpClient(bool $singleton = true): ?ClientInterface
    {
        return Discover::httpClient($singleton);
    }

    protected function discoverHttpClientOrFail(bool $singleton = true): ClientInterface
    {
        $client = $this->discoverHttpClient($singleton);

        if (! $client instanceof ClientInterface) {
            throw new RuntimeException('HTTP client not found');
        }

        return $client;
    }

    protected function discoverHttpRequestFactory(bool $singleton = true): ?RequestFactoryInterface
    {
        return Discover::httpRequestFactory($singleton);
    }

    protected function discoverHttpRequestFactoryOrFail(bool $singleton = true): RequestFactoryInterface
    {
        $requestFactory = $this->discoverHttpRequestFactory($singleton);

        if (! $requestFactory instanceof RequestFactoryInterface) {
            throw new RuntimeException('HTTP request factory not found');
        }

        return $requestFactory;
    }

    protected function discoverHttpUriFactory(bool $singleton = true): ?UriFactoryInterface
    {
        return Discover::httpUriFactory($singleton);
    }

    protected function discoverHttpUriFactoryOrFail(bool $singleton = true): UriFactoryInterface
    {
        $uriFactory = $this->discoverHttpUriFactory($singleton);

        if (! $uriFactory instanceof UriFactoryInterface) {
            throw new RuntimeException('HTTP URI factory not found');
        }

        return $uriFactory;
    }

    protected function discoverHttpStreamFactory(bool $singleton = true): ?StreamFactoryInterface
    {
        return Discover::httpStreamFactory($singleton);
    }

    protected function discoverHttpStreamFactoryOrFail(bool $singleton = true): StreamFactoryInterface
    {
        $streamFactory = $this->discoverHttpStreamFactory($singleton);

        if (! $streamFactory instanceof StreamFactoryInterface) {
            throw new RuntimeException('HTTP stream factory not found');
        }

        return $streamFactory;
    }

    protected function discoverEventDispatcher(bool $singleton = true): ?EventDispatcherInterface
    {
        return Discover::eventDispatcher($singleton);
    }

    protected function discoverEventDispatcherOrFail(bool $singleton = true): EventDispatcherInterface
    {
        $eventDispatcher = $this->discoverEventDispatcher($singleton);

        if (! $eventDispatcher instanceof EventDispatcherInterface) {
            throw new RuntimeException('Event dispatcher not found');
        }

        return $eventDispatcher;
    }

    protected function discoverCache(bool $singleton = true): ?CacheInterface
    {
        // @phpstan-ignore return.type
        return Discover::cache($singleton);
    }

    protected function discoverCacheOrFail(bool $singleton = true): CacheInterface
    {
        $cache = $this->discoverCache($singleton);

        if (! $cache instanceof CacheInterface) {
            throw new RuntimeException('Cache not found');
        }

        return $cache;
    }
}
