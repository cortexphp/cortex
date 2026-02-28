<?php

declare(strict_types=1);

namespace Cortex\Prompts\Factories;

use Throwable;
use PhpMcp\Client\Client;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Cortex\JsonSchema\Schema;
use Cortex\LLM\Contracts\Message;
use Cortex\Exceptions\PromptException;
use Cortex\JsonSchema\Types\ObjectSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\Prompts\Contracts\PromptFactory;
use Cortex\Prompts\Contracts\PromptTemplate;
use Cortex\LLM\Data\Messages\AssistantMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use PhpMcp\Client\Model\Content\PromptMessage;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\AudioContent;
use Cortex\LLM\Data\Messages\Content\ImageContent;
use PhpMcp\Client\JsonRpc\Results\GetPromptResult;
use PhpMcp\Client\Model\Definitions\PromptDefinition;
use PhpMcp\Client\Model\Definitions\PromptArgumentDefinition;

/**
 * @link https://modelcontextprotocol.io/docs/concepts/prompts
 */
class McpPromptFactory implements PromptFactory
{
    public function __construct(
        protected Client $client,
    ) {}

    public function make(string $name, array $config = []): PromptTemplate
    {
        try {
            $this->client->initialize();
            $promptDefinition = $this->getPromptDefinition($name);
            $compiledPrompt = $this->getCompiledPrompt($promptDefinition);
        } finally {
            $this->client->disconnect();
        }

        $builder = new ChatPromptBuilder();

        if ($promptDefinition->isTemplate()) {
            $builder->inputSchema($this->buildInputSchema($promptDefinition));
        }

        return $builder->messages($this->buildMessages($compiledPrompt))->build();
    }

    /**
     * Builds an input schema for the given prompt definition.
     */
    protected function buildInputSchema(PromptDefinition $prompt): ObjectSchema
    {
        $inputSchema = new ObjectSchema($prompt->name);

        if ($prompt->description !== null) {
            $inputSchema->description($prompt->description);
        }

        $properties = [];

        foreach ($prompt->arguments as $argument) {
            $property = Schema::string($argument->name)
                ->description($argument->description);

            if ($argument->required) {
                $property = $property->required();
            }

            $properties[] = $property;
        }

        return $inputSchema->properties(...$properties);
    }

    /**
     * Get the prompt definition for the given name.
     *
     * @throws \Cortex\Exceptions\PromptException
     */
    protected function getPromptDefinition(string $name): PromptDefinition
    {
        try {
            /** @var array<array-key, \PhpMcp\Client\Model\Definitions\PromptDefinition> $prompts */
            $prompts = $this->client->listPrompts();
        } catch (Throwable $e) {
            throw new PromptException('Failed to list prompts: ' . $e->getMessage(), $e->getCode(), previous: $e);
        }

        $prompt = collect($prompts)->firstWhere('name', $name);

        if ($prompt === null) {
            throw new PromptException('Prompt not found: ' . $name);
        }

        return $prompt;
    }

    /**
     * Get the compiled prompt for the given prompt definition.
     */
    protected function getCompiledPrompt(PromptDefinition $prompt): GetPromptResult
    {
        if ($prompt->isTemplate()) {
            $arguments = collect($prompt->arguments)->mapWithKeys(fn(PromptArgumentDefinition $argument): array => [
                $argument->name => Str::of($argument->name)->prepend('{')->append('}')->toString(),
            ])->toArray();

            return $this->client->getPrompt($prompt->name, $arguments);
        }

        return $this->client->getPrompt($prompt->name);
    }

    /**
     * Build the messages from a given compiled prompt.
     *
     * @return array<array-key, \Cortex\LLM\Contracts\Message>
     */
    protected function buildMessages(GetPromptResult $compiledPrompt): array
    {
        return array_map(function (PromptMessage $message): Message {
            $contentArray = $message->content->toArray();
            $content = match ($message->content->getType()) {
                'text' => new TextContent(Arr::get($contentArray, 'text')),
                'image' => new ImageContent(Arr::get($contentArray, 'data'), Arr::get($contentArray, 'mimeType')),
                'audio' => new AudioContent(Arr::get($contentArray, 'url'), Arr::get($contentArray, 'mimeType')),
                // "resource" type not supported for now
                default => throw new PromptException('Unsupported content type: ' . $message->content->getType()),
            };

            return match ($message->role) {
                'user' => new UserMessage([$content]),
                'assistant' => new AssistantMessage([$content]),
                default => throw new PromptException('Unsupported role: ' . $message->role),
            };
        }, $compiledPrompt->messages);
    }
}
