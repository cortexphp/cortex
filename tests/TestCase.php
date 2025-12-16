<?php

declare(strict_types=1);

namespace Cortex\Tests;

use Illuminate\Contracts\Config\Repository;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Orchestra\Testbench\Concerns\InteractsWithPest;

use function Orchestra\Testbench\package_path;

abstract class TestCase extends BaseTestCase
{
    use WithWorkbench;
    use InteractsWithPest;

    protected function defineEnvironment($app)
    {
        tap($app['config'], function (Repository $config): void {
            $config->set('cortex.model_info.ignore_features', true);
        });
    }

    public static function applicationBasePath()
    {
        return package_path('workbench');
    }
}
