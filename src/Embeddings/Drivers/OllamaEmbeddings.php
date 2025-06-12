<?php

declare(strict_types=1);

namespace Cortex\Embeddings\Drivers;

use Illuminate\Support\Facades\Http;
use Cortex\Exceptions\EmbeddingException;
use Cortex\Embeddings\Contracts\Embeddings;
use Cortex\Embeddings\Data\EmbeddingsResult;
use Illuminate\Http\Client\HttpClientException;

class OllamaEmbeddings implements Embeddings
{
    public function __construct(
        protected string $model,
        protected string $baseUri = 'http://localhost:11434',
        protected int $dimensions = 768,
    ) {}

    /**
     * @param array<int, string>|string $input
     *
     * @throws EmbeddingException
     */
    public function invoke(array|string $input): EmbeddingsResult
    {
        $params = [
            'model' => $this->model,
            'input' => $input,
        ];

        try {
            $response = Http::baseUrl($this->baseUri)
                ->throw()
                ->post('/api/embed', $params);
        } catch (HttpClientException $e) {
            throw new EmbeddingException($e->getMessage(), $e->getCode(), $e);
        }

        return new EmbeddingsResult(
            $response->json('embeddings'),
            $this->dimensions,
        );
    }

    public function withModel(string $model): static
    {
        $this->model = $model;

        return $this;
    }
}
