<?php

use Cortex\JsonSchema\Schema;

use function Cortex\Prompts\inputSchema;

inputSchema([
    Schema::string('name')->required(),
    Schema::boolean('formal')->required(),
]);
?>

@system
You are a helpful assistant.
@endsystem

@user
@if($formal)
Good day, {{ $name }}.
@else
Hey {{ $name }}!
@endif
@enduser

