<?php

declare(strict_types=1);

namespace Cortex\SDK\Anthropic\Requests;

use Override;
use Saloon\Http\Response;

class CountTokens extends CreateMessage
{
    #[Override]
    public function resolveEndpoint(): string
    {
        return '/messages/count_tokens';
    }

    #[Override]
    public function createDtoFromResponse(Response $response): mixed
    {
        return null;
    }
}
