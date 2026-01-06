<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

use Cortex\LLM\Streaming\AgUiDataStream;
use Cortex\LLM\Streaming\VercelDataStream;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

enum StreamingProtocol: string
{
    case AGUI = 'agui';

    case Vercel = 'vercel';

    public function driver(): StreamingProtocolDriver
    {
        return match ($this) {
            self::AGUI => new AgUiDataStream(),
            self::Vercel => new VercelDataStream(),
        };
    }
}
