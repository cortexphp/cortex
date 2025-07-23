<?php

declare(strict_types=1);

namespace Cortex\Prompts;

use Illuminate\Support\Manager;
use Cortex\Prompts\Factories\LangfusePromptFactory;

class PromptFactoryManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cortex.prompt_factory.default');
    }

    public function createLangfuseDriver(): LangfusePromptFactory
    {
        /** @var array<string, mixed> $config */
        $config = $this->config->get('cortex.prompt_factory.langfuse');

        return new LangfusePromptFactory(
            $config['username'] ?? '',
            $config['password'] ?? '',
            $config['base_uri'] ?? 'https://cloud.langfuse.com',
        );
    }
}
