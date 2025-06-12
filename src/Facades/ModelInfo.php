<?php

declare(strict_types=1);

namespace Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array<array-key, \Cortex\ModelInfo\Data\ModelInfo> getModels(\Cortex\ModelInfo\Enums\ModelProvider $provider)
 * @method static \Cortex\ModelInfo\Data\ModelInfo|null getModelInfo(\Cortex\ModelInfo\Enums\ModelProvider $provider, string $model)
 */
class ModelInfo extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cortex.model_info_factory';
    }
}
