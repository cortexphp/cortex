<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

use Cortex\LLM\Streaming\AgUiDataStream;
use Cortex\LLM\Streaming\VercelDataStream;
use Cortex\LLM\Streaming\VercelTextStream;
use Cortex\LLM\Streaming\DefaultDataStream;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

enum StreamingProtocol: string
{
    case Default = 'default';
    case AGUI = 'agui';
    case Vercel = 'vercel';
    case VercelText = 'vercel_text';

    public function driver(): StreamingProtocolDriver
    {
        return match ($this) {
            self::Default => new DefaultDataStream(),
            self::AGUI => new AgUiDataStream(),
            self::Vercel => new VercelDataStream(),
            self::VercelText => new VercelTextStream(),
        };
    }
}
