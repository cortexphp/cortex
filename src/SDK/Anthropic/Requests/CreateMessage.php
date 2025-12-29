<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Contracts\Body\HasBody;
use Saloon\Traits\Body\HasJsonBody;
use Cortex\SDK\Anthropic\Data\Messages\Message;
use Cortex\SDK\Anthropic\Data\Messages\MessageStream;

class CreateMessage extends Request implements HasBody
{
    use HasJsonBody;

    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        protected array $parameters,
    ) {}

    protected Method $method = Method::POST;

    public function resolveEndpoint(): string
    {
        return '/messages';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return array_filter(
            $this->parameters,
            fn(string $key): bool => $key !== 'betas',
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        $headers = [];
        $betas = $this->parameters['betas'] ?? [];

        if ($betas !== []) {
            $headers['anthropic-beta'] = implode(',', $betas);
        }

        return $headers;
    }

    public function createDtoFromResponse(Response $response): Message|MessageStream
    {
        return $this->parameters['stream'] ?? false
            ? MessageStream::fromResponse($response)
            : Message::fromResponse($response);
    }
}
