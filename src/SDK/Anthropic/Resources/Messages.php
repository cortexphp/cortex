<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Resources;

use Saloon\Http\BaseResource;
use Cortex\SDK\Anthropic\Data\Messages\Message;
use Cortex\SDK\Anthropic\Requests\CreateMessage;
use Cortex\SDK\Anthropic\Data\Messages\MessageStream;

class Messages extends BaseResource
{
    /**
     * Create a message or a streamed message.
     *
     * @param array<string, mixed> $parameters
     */
    public function create(array $parameters): Message|MessageStream
    {
        $response = $this->connector->send(new CreateMessage($parameters));

        return $response->throw()->dtoOrFail();
    }

    /**
     * Create a streamed message.
     *
     * @param array<string, mixed> $parameters
     */
    public function stream(array $parameters): MessageStream
    {
        return $this->create([
            ...$parameters,
            'stream' => true,
        ]);
    }
}
