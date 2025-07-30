<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Illuminate\Support\Manager;
use Cortex\Prompts\Factories\McpPromptFactory;
use Cortex\Prompts\Factories\LangfusePromptFactory;

class PromptFactoryManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cortex.prompt_factory.default');
    }

    public function createLangfuseDriver(): LangfusePromptFactory
    {
        /** @var array{username?: string, password?: string, base_uri?: string, cache_store?: ?string, cache_ttl?: int} $config */
        $config = $this->config->get('cortex.prompt_factory.langfuse');

        return new LangfusePromptFactory(
            $config['username'] ?? '',
            $config['password'] ?? '',
            $config['base_uri'] ?? 'https://cloud.langfuse.com',
            cache: $this->container->make('cache')->store($config['cache_store'] ?? null),
            cacheTtl: $config['cache_ttl'] ?? 3600,
        );
    }

    public function createMcpDriver(): McpPromptFactory
    {
        /** @var array{base_uri?: string} $config */
        $config = $this->config->get('cortex.prompt_factory.mcp');

        return new McpPromptFactory(
            $config['base_uri'] ?? 'http://localhost:3000',
        );
    }
}
