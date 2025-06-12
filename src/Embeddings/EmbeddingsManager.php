<?php

declare(strict_types=1);

namespace Cortex\Embeddings;

use OpenAI;
use Illuminate\Support\Manager;
use Cortex\Embeddings\Drivers\OllamaEmbeddings;
use Cortex\Embeddings\Drivers\OpenAIEmbeddings;

class EmbeddingsManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cortex.embeddings.default');
    }

    public function createOpenAIDriver(): OpenAIEmbeddings
    {
        /** @var array<string, mixed> $providerConfig */
        $providerConfig = $this->config->get('cortex.providers.openai');

        /** @var array<string, mixed> $embeddingsConfig */
        $embeddingsConfig = $this->config->get('cortex.embeddings.openai');

        $client = OpenAI::factory()->withApiKey($providerConfig['api_key']);

        if ($organization = $providerConfig['organization']) {
            $client->withOrganization($organization);
        }

        if ($baseUri = $providerConfig['base_uri']) {
            $client->withBaseUri($baseUri);
        }

        return new OpenAIEmbeddings(
            $client->make(),
            $embeddingsConfig['default_model'],
            $embeddingsConfig['default_dimensions'],
        );
    }

    public function createOllamaDriver(): OllamaEmbeddings
    {
        /** @var array<string, mixed> $providerConfig */
        $providerConfig = $this->config->get('cortex.providers.ollama');

        /** @var array<string, mixed> $embeddingsConfig */
        $embeddingsConfig = $this->config->get('cortex.embeddings.ollama');

        return new OllamaEmbeddings(
            $embeddingsConfig['default_model'],
            $providerConfig['base_uri'],
            $embeddingsConfig['default_dimensions'],
        );
    }
}
