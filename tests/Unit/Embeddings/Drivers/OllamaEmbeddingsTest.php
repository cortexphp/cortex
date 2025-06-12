<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Embeddings\Drivers;

use Cortex\Embeddings\Drivers\OllamaEmbeddings;

test('it can create embeddings', function (): void {
    $embeddings = new OllamaEmbeddings('nomic-embed-text');
    $result = $embeddings->invoke('Hello, world!');

    dd($result);
    expect($result)->toBeArray();
})->skip();
