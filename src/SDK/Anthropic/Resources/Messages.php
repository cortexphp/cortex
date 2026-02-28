<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Resources;

use Saloon\Http\Response;
use Saloon\Http\Connector;
use Saloon\Http\BaseResource;
use Illuminate\Contracts\Cache\Repository;
use Cortex\SDK\Anthropic\Requests\CountTokens;
use Cortex\SDK\Anthropic\Requests\CreateMessage;

class Messages extends BaseResource
{
    public function __construct(
        Connector $connector,
        protected ?Repository $cacheStore = null,
        protected ?int $cacheExpiryInSeconds = null,
    ) {
        parent::__construct($connector);
    }

    /**
     * Create a message or a streamed message.
     *
     * @param array<string, mixed> $parameters
     */
    public function create(array $parameters, bool $cacheEnabled = false): Response
    {
        $request = new CreateMessage(
            $parameters,
            $this->cacheStore,
            $this->cacheExpiryInSeconds,
        );

        if ($cacheEnabled) {
            $request->enableCaching();
        } else {
            $request->disableCaching();
        }

        $response = $this->connector->send($request);

        return $response->throw();
    }

    /**
     * Create a streamed message.
     *
     * @param array<string, mixed> $parameters
     */
    public function stream(array $parameters, bool $cacheEnabled = false): Response
    {
        return $this->create([
            ...$parameters,
            'stream' => true,
        ], $cacheEnabled);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function countTokens(array $parameters, bool $cacheEnabled = false): int
    {
        $request = new CountTokens(
            $parameters,
            $this->cacheStore,
            $this->cacheExpiryInSeconds,
        );

        if ($cacheEnabled) {
            $request->enableCaching();
        } else {
            $request->disableCaching();
        }

        $response = $this->connector->send($request);

        return $response->throw()->json('input_tokens');
    }
}
