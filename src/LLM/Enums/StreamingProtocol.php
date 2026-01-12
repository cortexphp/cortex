<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

use Cortex\LLM\Streaming\TextStream;
use Cortex\LLM\Streaming\RawDataStream;
use Cortex\LLM\Streaming\AgUiDataStream;
use Cortex\LLM\Streaming\VercelDataStream;
use Cortex\LLM\Contracts\StreamingProtocolDriver;

enum StreamingProtocol: string
{
    case Raw = 'raw';
    case AGUI = 'agui';
    case Vercel = 'vercel';
    case Text = 'vercel_text';

    public function driver(): StreamingProtocolDriver
    {
        return match ($this) {
            self::Raw => new RawDataStream(),
            self::AGUI => new AgUiDataStream(),
            self::Vercel => new VercelDataStream(),
            self::Text => new TextStream(),
        };
    }
}
