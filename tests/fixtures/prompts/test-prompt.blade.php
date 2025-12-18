<?php

use Cortex\JsonSchema\Schema;

use function Cortex\Prompts\llm;
use function Cortex\Prompts\inputSchema;
use function Cortex\Prompts\structuredOutput;

inputSchema([
    Schema::string('topic')->required(),
]);

llm('lmstudio', 'gpt-oss:20b', [
    'temperature' => 1.5,
    'max_tokens' => 500,
]);

structuredOutput([
    Schema::string('setup')->required(),
    Schema::string('punchline')->required(),
]);
?>

@system
You are a professional comedian.
@endsystem

@user
Tell me a joke about {{ $topic }}.
@enduser

