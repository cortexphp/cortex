<?php

declare(strict_types=1);

namespace Cortex\Console;

use Cortex\Cortex;
use Cortex\Agents\Agent;
use InvalidArgumentException;
use Illuminate\Console\Command;
use Cortex\Facades\AgentRegistry;

use function Laravel\Prompts\info;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\table;
use function Laravel\Prompts\error as promptsError;

class AgentChat extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cortex:chat {agent : The name of the agent to chat with} {--debug : Show debug information including tool calls}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Start an interactive chat session with a Cortex agent';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $agent = $this->getAgent();

        if ($agent === null) {
            return self::FAILURE;
        }

        // Create and start the TUI
        $chatPrompt = new ChatPrompt($agent, $this->option('debug'));
        $chatPrompt->prompt();

        outro('Goodbye!');

        return self::SUCCESS;
    }

    protected function getAgent(): ?Agent
    {
        $agentName = $this->argument('agent');

        try {
            return Cortex::agent($agentName);
        } catch (InvalidArgumentException) {
            promptsError(sprintf("Agent '%s' not found in registry.", $agentName));

            $availableAgents = AgentRegistry::names();

            if (! empty($availableAgents)) {
                info('Available agents:');
                table(
                    headers: ['Name'],
                    rows: array_map(fn(string $name): array => [$name], $availableAgents),
                );
            }

            return null;
        }
    }
}
