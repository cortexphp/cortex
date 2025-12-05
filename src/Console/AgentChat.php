<?php

declare(strict_types=1);

namespace Cortex\Console;

use Throwable;
use Cortex\Cortex;
use Cortex\Agents\Agent;
use InvalidArgumentException;
use Cortex\LLM\Enums\ChunkType;
use Illuminate\Console\Command;
use Cortex\Facades\AgentRegistry;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\UserMessage;

class AgentChat extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cortex:chat {agent : The name of the agent to chat with}';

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

        $this->info('Chatting with agent: ' . $agent->getName());
        $this->line("Type 'exit' or 'quit' to end the conversation.\n");

        while (true) {
            $userInput = $this->ask('You');

            if ($userInput === null || in_array(strtolower(trim($userInput)), ['exit', 'quit', 'q'], true)) {
                $this->info('Goodbye!');
                break;
            }

            if (trim($userInput) === '') {
                continue;
            }

            try {
                $this->line("\nAgent:");
                $this->streamAgentResponse($agent, new UserMessage($userInput));
                $this->newLine();
            } catch (Throwable $e) {
                $this->renderErrorMessage($e->getMessage());

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Stream the agent's response and display it in real-time.
     */
    protected function streamAgentResponse(Agent $agent, UserMessage $userMessage): void
    {
        $result = $agent->stream(messages: [$userMessage]);

        $lastContentLength = 0;

        foreach ($result as $chunk) {
            // Handle different chunk types
            match ($chunk->type) {
                ChunkType::TextDelta => $this->handleTextDelta($chunk, $lastContentLength),
                ChunkType::TextStart => $this->handleTextStart(),
                ChunkType::TextEnd => $this->handleTextEnd(),
                ChunkType::ToolInputStart => $this->handleToolInputStart($chunk),
                ChunkType::ToolInputEnd => $this->handleToolInputEnd($chunk),
                ChunkType::ToolOutputEnd => $this->handleToolOutputEnd($chunk),
                ChunkType::StepStart => $this->handleStepStart(),
                ChunkType::StepEnd => $this->handleStepEnd(),
                ChunkType::RunStart => $this->handleRunStart(),
                ChunkType::RunEnd => $this->handleRunEnd(),
                ChunkType::Error => $this->handleError($chunk),
                default => null,
            };

            // Update last displayed length from contentSoFar for final chunks
            if ($chunk->isFinal && $chunk->contentSoFar !== '') {
                $lastContentLength = strlen($chunk->contentSoFar);
            }
        }
    }

    /**
     * Handle text delta chunks - display incremental text updates.
     */
    protected function handleTextDelta(ChatGenerationChunk $chunk, int &$lastContentLength): void
    {
        // Use contentSoFar to get the cumulative text and display only the new part
        if ($chunk->contentSoFar !== '') {
            $newText = substr($chunk->contentSoFar, $lastContentLength);

            if ($newText !== '') {
                $this->output->write($newText);
                $lastContentLength = strlen($chunk->contentSoFar);
            }
        } else {
            // Fallback to text() if contentSoFar is not available
            $text = $chunk->text();

            if ($text !== null && $text !== '') {
                $this->output->write($text);
            }
        }
    }

    /**
     * Handle text start chunks.
     */
    protected function handleTextStart(): void
    {
        // Text start - no visual output needed
    }

    /**
     * Handle text end chunks.
     */
    protected function handleTextEnd(): void
    {
        // Text end - ensure newline
        $this->newLine();
    }

    /**
     * Handle tool input start chunks.
     */
    protected function handleToolInputStart(ChatGenerationChunk $chunk): void
    {
        $toolCalls = $chunk->message->toolCalls;

        if ($toolCalls === null || $toolCalls->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->line('<fg=cyan>🔧 Calling tools:</fg=cyan>');
        foreach ($toolCalls as $toolCall) {
            $this->line(sprintf('  - <fg=yellow>%s</fg=yellow>', $toolCall->function->name));
        }
    }

    /**
     * Handle tool input end chunks.
     */
    protected function handleToolInputEnd(ChatGenerationChunk $chunk): void
    {
        // Tool input complete - already displayed in start
    }

    /**
     * Handle tool output end chunks.
     */
    protected function handleToolOutputEnd(ChatGenerationChunk $chunk): void
    {
        $this->line('<fg=green>✓ Tool execution complete</fg=green>');
    }

    /**
     * Handle step start chunks.
     */
    protected function handleStepStart(): void
    {
        // Step start - no visual output needed for now
    }

    /**
     * Handle step end chunks.
     */
    protected function handleStepEnd(): void
    {
        // Step end - no visual output needed
    }

    /**
     * Handle run start chunks.
     */
    protected function handleRunStart(): void
    {
        // Run start - no visual output needed
    }

    /**
     * Handle run end chunks.
     */
    protected function handleRunEnd(): void
    {
        // Run end - no visual output needed
    }

    /**
     * Handle error chunks.
     */
    protected function handleError(ChatGenerationChunk $chunk): void
    {
        $this->renderErrorMessage($chunk->exception?->getMessage() ?? 'An error occurred');
    }

    protected function renderErrorMessage(string $message): void
    {
        $this->newLine();
        $this->error('Error: ' . $message);
    }

    protected function getAgent(): ?Agent
    {
        $agentName = $this->argument('agent');

        try {
            return Cortex::agent($agentName);
        } catch (InvalidArgumentException $e) {
            $this->error(sprintf("Agent '%s' not found in registry.", $agentName));

            $availableAgents = AgentRegistry::names();

            if (! empty($availableAgents)) {
                $this->info('Available agents:');
                foreach ($availableAgents as $name) {
                    $this->line('  - ' . $name);
                }
            }

            return null;
        }
    }
}
