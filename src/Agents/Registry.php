<?php

declare(strict_types=1);

namespace Cortex\Agents;

use InvalidArgumentException;

final class Registry
{
    /**
     * Registered agents.
     *
     * @var array<string, Agent|class-string<AbstractAgentBuilder>>
     */
    private array $agents = [];

    /**
     * Register an agent instance or class.
     *
     * @param \Cortex\Agents\Agent|class-string<\Cortex\Agents\AbstractAgentBuilder> $agent
     */
    public function register(Agent|string $agent, ?string $idOverride = null): void
    {
        if (is_string($agent)) {
            if (! class_exists($agent)) {
                throw new InvalidArgumentException(
                    sprintf('Agent class [%s] does not exist.', $agent),
                );
            }

            // @phpstan-ignore function.alreadyNarrowedType
            if (! is_subclass_of($agent, AbstractAgentBuilder::class)) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Agent class [%s] must extend %s.',
                        $agent,
                        AbstractAgentBuilder::class,
                    ),
                );
            }

            $id = $agent::id();
        } else {
            $id = $agent->getId();
        }

        $this->agents[$idOverride ?? $id] = $agent;
    }

    /**
     * Get an agent instance by id.
     *
     * @param array<string, mixed> $parameters
     *
     * @throws \InvalidArgumentException
     */
    public function get(string $id, array $parameters = []): Agent
    {
        if (! isset($this->agents[$id])) {
            throw new InvalidArgumentException(
                sprintf('Agent [%s] not found.', $id),
            );
        }

        $agent = $this->agents[$id];

        if ($agent instanceof Agent) {
            return $agent;
        }

        /** @var AbstractAgentBuilder $agent */
        return $agent::make($parameters);
    }

    /**
     * Check if an agent is registered.
     */
    public function has(string $id): bool
    {
        return isset($this->agents[$id]);
    }

    /**
     * Get all registered agent ids.
     *
     * @return array<int, string>
     */
    public function ids(): array
    {
        return array_keys($this->agents);
    }

    /**
     * @return array<int, array{id: string, name: string, description: string}>
     */
    public function toArray(): array
    {
        return collect($this->agents)
            ->map(function (string|Agent $agent): Agent {
                return $agent instanceof Agent ? $agent : $agent::make();
            })
            ->map(function (Agent $agent): array {
                return [
                    'id' => $agent->getId(),
                    'name' => $agent->getName(),
                    'description' => $agent->getDescription(),
                ];
            })
            ->values()
            ->toArray();
    }
}
