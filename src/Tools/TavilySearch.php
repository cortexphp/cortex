<?php

declare(strict_types=1);

namespace Cortex\Tools;

use SensitiveParameter;
use Cortex\LLM\Data\ToolCall;
use Cortex\JsonSchema\SchemaFactory;
use Illuminate\Support\Facades\Http;
use Cortex\JsonSchema\Types\ObjectSchema;

class TavilySearch extends AbstractTool
{
    public function __construct(
        #[SensitiveParameter]
        protected string $apiKey,
    ) {}

    public function name(): string
    {
        return 'web_search';
    }

    public function description(): string
    {
        return 'Search the web for accurate and up to date information.';
    }

    public function schema(): ObjectSchema
    {
        return SchemaFactory::object()
            ->properties(
                SchemaFactory::string('query')->description('The search query.'),
            );
    }

    /**
     * @param ToolCall|array<int, mixed> $toolCall
     */
    public function invoke(ToolCall|array $toolCall = []): string
    {
        $arguments = $this->getArguments($toolCall);
        $searchQuery = $arguments['query'];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ])->post('https://api.tavily.com/search', [
            'query' => $searchQuery,
            'include_answer' => 'basic',
        ]);

        return $response->json('answer') ?? 'No answer found';
    }
}
