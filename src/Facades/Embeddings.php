<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Cortex\Embeddings\Contracts\Embeddings driver(string $driver = null)
 * @method static \Cortex\Embeddings\Contracts\Embeddings withModel(string $model)
 * @method static \Cortex\Embeddings\Data\EmbeddingsResult invoke(array<int, string>|string $input)
 * @method static string getDefaultDriver()
 *
 * @see \Cortex\Embeddings\EmbeddingsManager
 */
class Embeddings extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cortex.embeddings';
    }
}
