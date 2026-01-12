<?php

use Cortex\Attributes\Tool;
use Cortex\JsonSchema\Schema;
use Cortex\Tools\Prebuilt\GetCurrentWeatherTool;

use function Cortex\Prompts\llm;
use function Cortex\Prompts\tools;
use function Cortex\Prompts\inputSchema;

inputSchema([
    Schema::string('query')->required(),
]);

llm('openai', 'gpt-4');

tools([
    GetCurrentWeatherTool::class,
    #[Tool(name: 'get_weather', description: 'Get the weather for a given location')]
    fn(string $query): string => 'The weather in ' . $query . ' is sunny.',
]);
?>

@system
You are a helpful assistant with access to tools.
@endsystem

@user
{{ $query }}
@enduser

