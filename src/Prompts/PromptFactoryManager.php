<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Illuminate\Support\Manager;
use Cortex\Prompts\Factories\McpPromptFactory;
use Cortex\Prompts\Factories\BladePromptFactory;
use Cortex\Prompts\Factories\LangfusePromptFactory;

class PromptFactoryManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cortex.prompt_factory.default');
    }

    public function createLangfuseDriver(): LangfusePromptFactory
    {
        /** @var array{username?: string, password?: string, base_uri?: string, cache?: array{store?: ?string, ttl?: int}} $config */
        $config = $this->config->get('cortex.prompt_factory.langfuse');

        return new LangfusePromptFactory(
            $config['username'] ?? '',
            $config['password'] ?? '',
            $config['base_uri'] ?? 'https://cloud.langfuse.com',
            cache: $this->container->make('cache')->store($config['cache']['store'] ?? null),
            cacheTtl: $config['cache']['ttl'] ?? 3600,
        );
    }

    public function createMcpDriver(): McpPromptFactory
    {
        /** @var array{server?: string} $config */
        $config = $this->config->get('cortex.prompt_factory.mcp');

        return new McpPromptFactory(
            $this->container->make('cortex.mcp_server')->driver($config['server'] ?? null),
        );
    }

    public function createBladeDriver(): BladePromptFactory
    {
        /** @var array{path?: string} $config */
        $config = $this->config->get('cortex.prompt_factory.blade');

        return new BladePromptFactory(
            $config['path'] ?? base_path('resources/views/prompts'),
        );
    }
}
