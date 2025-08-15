<?php

declare(strict_types=1);

namespace Cortex\Prompts\Factories;

use Throwable;
use PhpMcp\Client\Client;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Cortex\LLM\Contracts\Message;
use Cortex\JsonSchema\SchemaFactory;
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
        $this->client->initialize();

        // TODO: I might need to proceed with the idea of using objects as prompt content.
        // This is due to the MCP prompt being compiled at runtime via getPrompt.

        try {
            /** @var array<array-key, \PhpMcp\Client\Model\Definitions\PromptDefinition> $prompts */
            $prompts = $this->client->listPrompts();
        } catch (Throwable $e) {
            throw new PromptException('Failed to list prompts: ' . $e->getMessage(), previous: $e);
        }

        $prompt = collect($prompts)->firstWhere('name', $name);

        if ($prompt === null) {
            throw new PromptException('Prompt not found: ' . $name);
        }

        $builder = new ChatPromptBuilder();

        if ($prompt->isTemplate()) {
            $builder->inputSchema($this->buildInputSchema($prompt));

            $arguments = collect($prompt->arguments)->mapWithKeys(fn(PromptArgumentDefinition $argument) => [
                $argument->name => Str::of($argument->name)->prepend('{')->append('}')->toString(),
            ])->toArray();

            $compiledPrompt = $this->client->getPrompt($name, $arguments);
        } else {
            $compiledPrompt = $this->client->getPrompt($name);
        }

        // TODO: make sure this is in finally block.
        $this->client->disconnect();

        $messages = array_map(function (PromptMessage $message): Message {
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

        return $builder->messages($messages)->build();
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
            $property = SchemaFactory::string($argument->name)
                ->description($argument->description);

            if ($argument->required) {
                $property = $property->required();
            }

            $properties[] = $property;
        }

        return $inputSchema->properties(...$properties);
    }
}
