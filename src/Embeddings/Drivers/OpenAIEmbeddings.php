<?php

declare(strict_types=1);

namespace Cortex\Embeddings\Drivers;

use OpenAI\Contracts\ClientContract;
use Cortex\Embeddings\Contracts\Embeddings;
use Cortex\Embeddings\Data\EmbeddingsResult;
use OpenAI\Responses\Embeddings\CreateResponseEmbedding;

class OpenAIEmbeddings implements Embeddings
{
    public function __construct(
        protected readonly ClientContract $client,
        protected string $model,
        protected int $dimensions = 1536,
        protected string $encodingType = 'float',
    ) {}

    /**
     * @param array<int, string>|string $input
     */
    public function invoke(array|string $input): EmbeddingsResult
    {
        $response = $this->client->embeddings()->create([
            'model' => $this->model,
            'input' => $input,
            'dimensions' => $this->dimensions,
            'encoding_type' => $this->encodingType,
        ]);

        return new EmbeddingsResult(
            array_map(fn(CreateResponseEmbedding $embedding): array => $embedding->embedding, $response->embeddings),
            $this->dimensions,
        );
    }

    public function withModel(string $model): static
    {
        $this->model = $model;

        return $this;
    }
}
