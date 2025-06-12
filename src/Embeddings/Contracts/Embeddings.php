<?php

declare(strict_types=1);

namespace Cortex\Embeddings\Contracts;

use Cortex\Embeddings\Data\EmbeddingsResult;

interface Embeddings
{
    /**
     * @param array<int, string>|string $input
     */
    public function invoke(array|string $input): EmbeddingsResult;

    /**
     * Specify the model to use for the embeddings.
     */
    public function withModel(string $model): static;
}
