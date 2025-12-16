<?php

use Cortex\JsonSchema\Schema;

use function Cortex\Prompts\inputSchema;

inputSchema([
    Schema::string('name')->required(),
    Schema::string('items')->required(),
]);
?>

@system
You are a helpful assistant.
@endsystem

@user
Hello {{ $name }}, you have {{ count(explode(',', $items)) }} items: {{ $items }}.
@enduser

