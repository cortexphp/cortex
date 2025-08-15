<?php

declare(strict_types=1);

namespace Cortex\Mcp;

use Override;
use PhpMcp\Client\Client;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Illuminate\Support\Manager;
use PhpMcp\Client\ServerConfig;

class McpServerManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cortex.mcp_servers.default');
    }

    #[Override]
    protected function createDriver($driver): Client // @pest-ignore-type
    {
        $config = $this->config->get('cortex.mcp_servers.' . $driver);

        if ($config === null) {
            throw new InvalidArgumentException(sprintf('Driver [%s] not supported.', $driver));
        }

        $serverConfig = ServerConfig::fromArray($driver, [
            'transport' => Arr::get($config, 'transport'),
            'url' => Arr::get($config, 'url'),
            'command' => Arr::get($config, 'command'),
            'args' => Arr::get($config, 'args'),
            'headers' => Arr::get($config, 'headers'),
            'sessionId' => Arr::get($config, 'sessionId'),
            'timeout' => Arr::get($config, 'timeout'),
            'env' => Arr::get($config, 'env'),
        ]);

        $clientBuilder = Client::make()
            ->withClientInfo('cortex-php', '1.0.0')
            ->withServerConfig($serverConfig);

        // if ($config['cache'] ?? false) {
        //     $clientBuilder->withCache(
        //         $this->container->make('cache')->store($config['cache']['store'] ?? null),
        //         $config['cache']['ttl'] ?? 3600,
        //     );
        // }

        return $clientBuilder->build();
    }
}
