<?php

declare(strict_types=1);

namespace Cortex\Tests;

use Dotenv\Dotenv;
use Illuminate\Contracts\Config\Repository;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Orchestra\Testbench\Concerns\InteractsWithPest;

abstract class TestCase extends BaseTestCase
{
    use WithWorkbench;
    use InteractsWithPest;

    protected function defineEnvironment($app)
    {
        Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

        tap($app['config'], function (Repository $config): void {
            $config->set('cortex.llm.openai.options.api_key', env('OPENAI_API_KEY'));
            $config->set('cortex.llm.groq.options.api_key', env('GROQ_API_KEY'));
            $config->set('cortex.llm.xai.options.api_key', env('XAI_API_KEY'));
            $config->set('cortex.llm.anthropic.options.api_key', env('ANTHROPIC_API_KEY'));
            $config->set('cortex.llm.github.options.api_key', env('GITHUB_API_KEY'));
            $config->set('cortex.model_info.ignore_features', true);
            // $config->set('cache.default', 'file');
        });
    }
}
