<?php

use function Cortex\Prompts\llm;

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
