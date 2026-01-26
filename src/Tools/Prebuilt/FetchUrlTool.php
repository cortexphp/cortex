<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class FetchUrlTool extends AbstractTool
{
    public function name(): string
    {
        return 'fetch_url';
    }

    public function description(): string
    {
        return 'Fetch the contents of a URL.';
    }

    public function schema(): ObjectSchema
    {
        return Schema::object()
            ->properties(
                Schema::string('url')
                    ->description('The URL to fetch')
                    ->required(),
            );
    }

    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        $arguments = $this->getArguments($toolCall);

        $url = $arguments['url'];

        $response = file_get_contents($url);

        if ($response === false) {
            return sprintf('Failed to fetch URL: %s', $url);
        }

        return [
            'url' => $url,
            'contents' => $response,
        ];
    }
}
