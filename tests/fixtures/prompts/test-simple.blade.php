<?php

use Cortex\JsonSchema\Schema;

use function Cortex\Prompts\inputSchema;

inputSchema([
    Schema::string('query')->required(),
]);
?>
Hello {{ $query }}!

