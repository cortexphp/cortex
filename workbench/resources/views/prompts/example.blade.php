<?php

use Cortex\JsonSchema\Schema;

use function Cortex\Prompts\llm;
use function Cortex\Prompts\inputSchema;

// Define the input schema
inputSchema([
    Schema::string('name')->required(),
    Schema::string('language')->required(),
]);

// Configure the LLM
llm('lmstudio', 'openai/gpt-oss-20b', [
    'temperature' => 0.7,
    'max_tokens' => 1000,
]);
?>

@system
You are a helpful coding assistant who writes clean, well-documented code.
@endsystem

@user
Write a hello world program in {{ $language }} for a person named {{ $name }}.
@enduser

