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
    public function register(Agent|string $agent, ?string $nameOverride = null): void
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

            $name = $agent::name();
        } else {
            $name = $agent->getName();
        }

        $this->agents[$nameOverride ?? $name] = $agent;
    }

    /**
     * Get an agent instance by name.
     *
     * @param array<string, mixed> $parameters
     *
     * @throws \InvalidArgumentException
     */
    public function get(string $name, array $parameters = []): Agent
    {
        if (! isset($this->agents[$name])) {
            throw new InvalidArgumentException(
                sprintf('Agent [%s] not found.', $name),
            );
        }

        $agent = $this->agents[$name];

        if ($agent instanceof Agent) {
            return $agent;
        }

        /** @var AbstractAgentBuilder $agent */
        return $agent::make($parameters);
    }

    /**
     * Check if an agent is registered.
     */
    public function has(string $name): bool
    {
        return isset($this->agents[$name]);
    }

    /**
     * Get all registered agent names.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys($this->agents);
    }
}
