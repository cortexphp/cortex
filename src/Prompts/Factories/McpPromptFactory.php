<?php

declare(strict_types=1);

namespace Cortex\Prompts\Factories;

use Cortex\Prompts\Contracts\PromptFactory;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\Prompts\Templates\ChatPromptTemplate;

/**
 * @link https://modelcontextprotocol.io/docs/concepts/prompts
 */
class McpPromptFactory implements PromptFactory
{
    public function __construct(
        protected string $baseUri,
    ) {}

    public function make(string $name, array $config = []): PromptTemplate
    {
        // TODO: Implement
        return new ChatPromptTemplate([]);
    }
}
