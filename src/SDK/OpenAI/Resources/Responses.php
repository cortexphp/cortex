<?php

declare(strict_types=1);

namespace Cortex\SDK\OpenAI\Resources;

use Saloon\Http\Response;
use Saloon\Http\Connector;
use Saloon\Http\BaseResource;
use Illuminate\Contracts\Cache\Repository;
use Cortex\SDK\OpenAI\Requests\CreateResponse;

class Responses extends BaseResource
{
    public function __construct(
        Connector $connector,
        protected ?Repository $cacheStore = null,
        protected ?int $cacheExpiryInSeconds = null,
    ) {
        parent::__construct($connector);
    }

    /**
     * Create a response or a streamed response.
     *
     * @param array<string, mixed> $parameters
     */
    public function create(array $parameters, bool $cacheEnabled = false): Response
    {
        $request = new CreateResponse(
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
}
