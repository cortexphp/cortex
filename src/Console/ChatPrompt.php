<?php

declare(strict_types=1);

namespace Cortex\Console;

use Throwable;
use Cortex\Agents\Agent;
use Laravel\Prompts\Key;
use Laravel\Prompts\Prompt;
use Cortex\LLM\Enums\ChunkType;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\LLM\Data\Messages\UserMessage;

class ChatPrompt extends Prompt
{
    /**
     * Chat message history.
     *
     * @var array<int, array{role: string, content: string}>
     */
    public array $messages = [];

    /**
     * Current agent being chatted with.
     */
    public ?Agent $agent = null;

    /**
     * Current input buffer.
     */
    public string $inputBuffer = '';

    /**
     * Whether we're waiting for agent response.
     */
    public bool $waitingForResponse = false;

    /**
     * Current streaming response content.
     */
    public string $streamingContent = '';

    /**
     * Terminal height for layout calculations.
     */
    public int $terminalHeight = 24;

    /**
     * Scroll offset (number of lines scrolled up from bottom).
     */
    public int $scrollOffset = 0;

    /**
     * Whether to auto-scroll to bottom when new messages arrive.
     */
    public bool $autoScroll = true;

    /**
     * Current tool calls being executed (for debug display).
     *
     * @var array<int, array{name: string, status: string}>
     */
    public array $toolCalls = [];

    /**
     * Last render timestamp for throttling.
     */
    private float $lastRenderTime = 0.0;

    /**
     * Minimum time between renders (in seconds) to prevent flickering.
     */
    private float $renderThrottle = 0.05; // 50ms = ~20 FPS max

    public function __construct(
        Agent $agent, /**
     * Whether debug mode is enabled.
     */
        public bool $debug = false,
    ) {
        $this->agent = $agent;
        $this->terminalHeight = $this->getTerminalHeight();

        // Register the renderer
        static::$themes['default'][self::class] = ChatRenderer::class;

        $this->listenForKeys();
    }

    public function value(): mixed
    {
        return true;
    }

    protected function listenForKeys(): void
    {
        $this->on('key', function ($key): void {
            // Don't process keys while waiting for response (except scrolling)
            if ($this->waitingForResponse) {
                // Allow scrolling even while waiting
                $this->handleScrollKeys($key);

                return;
            }

            // Handle escape sequences (arrow keys, etc.)
            if ($key[0] === "\e") {
                $this->handleScrollKeys($key);

                return;
            }

            // Handle regular keys
            foreach (mb_str_split($key) as $char) {
                if ($char === Key::ENTER) {
                    $this->handleSubmit();

                    return;
                }

                if ($char === Key::BACKSPACE || $char === "\x7f") {
                    $this->inputBuffer = mb_substr($this->inputBuffer, 0, -1);

                    return;
                }

                // Handle Ctrl+C or 'q' to quit (only if input is empty)
                if ($char === 'q' && ($this->inputBuffer === '' || $this->inputBuffer === '0')) {
                    $this->quit();

                    return;
                }

                // Add character to input buffer (excluding control characters except tab)
                if (ord($char) >= 32 || $char === "\t") {
                    $this->inputBuffer .= $char;
                }
            }
        });
    }

    protected function handleScrollKeys(string $key): void
    {
        // Handle arrow keys and page up/down for scrolling
        // String constants can be compared directly, array constants need Key::oneOf()
        if ($key === Key::UP || $key === Key::UP_ARROW) {
            $this->scrollUp();
        } elseif ($key === Key::DOWN || $key === Key::DOWN_ARROW) {
            $this->scrollDown();
        } elseif ($key === Key::PAGE_UP) {
            $this->scrollPageUp();
        } elseif ($key === Key::PAGE_DOWN) {
            $this->scrollPageDown();
        } elseif (Key::oneOf(Key::HOME, $key)) {
            $this->scrollToTop();
        } elseif (Key::oneOf(Key::END, $key)) {
            $this->scrollToBottom();
        }
    }

    protected function scrollUp(int $lines = 3): void
    {
        // Set a very large scroll offset - the renderer will clamp it to the correct max
        $this->scrollOffset += $lines;
        $this->autoScroll = false;
    }

    protected function scrollDown(int $lines = 3): void
    {
        $this->scrollOffset = max(0, $this->scrollOffset - $lines);

        if ($this->scrollOffset === 0) {
            $this->autoScroll = true;
        }
    }

    protected function scrollPageUp(): void
    {
        $pageSize = $this->terminalHeight - 8;
        $this->scrollUp($pageSize);
    }

    protected function scrollPageDown(): void
    {
        $pageSize = $this->terminalHeight - 8;
        $this->scrollDown($pageSize);
    }

    protected function scrollToTop(): void
    {
        // Set a very large scroll offset - the renderer will clamp it to show from index 0
        $this->scrollOffset = PHP_INT_MAX;
        $this->autoScroll = false;
    }

    protected function scrollToBottom(): void
    {
        $this->scrollOffset = 0;
        $this->autoScroll = true;
    }

    protected function getTotalLines(): int
    {
        $lines = [];

        // Calculate wrap width to match renderer (terminal width - 4 for box - 10 for prefix)
        // Use terminal width if available, otherwise default to 80
        $terminalWidth = $this->getTerminalWidth();
        $wrapWidth = max(50, $terminalWidth - 14); // Match renderer calculation

        // Count lines from messages (matching renderer logic)
        foreach ($this->messages as $message) {
            $wrapped = wordwrap($message['content'], $wrapWidth, "\n", true);
            $contentLines = explode("\n", $wrapped);
            // Each message adds lines (prefix is on first line, continuation lines are indented)
            $lines = array_merge($lines, $contentLines);
            $lines[] = ''; // Empty line between messages
        }

        // Add streaming content if available (matching renderer logic)
        if ($this->waitingForResponse && $this->streamingContent !== '') {
            $wrapped = wordwrap($this->streamingContent, $wrapWidth, "\n", true);
            $streamingLines = explode("\n", $wrapped);
            $lines = array_merge($lines, $streamingLines);
            $lines[] = '';
        } elseif ($this->waitingForResponse) {
            $lines[] = ''; // "Thinking..." line
            $lines[] = '';
        }

        return count($lines);
    }

    protected function getTerminalWidth(): int
    {
        if (function_exists('shell_exec') && ! in_array('shell_exec', explode(',', ini_get('disable_functions')), true)) {
            $width = (int) shell_exec('tput cols 2>/dev/null');

            if ($width > 0) {
                return $width;
            }
        }

        return 80; // Default fallback
    }

    protected function handleToolInputStart(ChatGenerationChunk $chunk): void
    {
        $toolCalls = $chunk->message->toolCalls;

        if ($toolCalls === null || $toolCalls->isEmpty()) {
            return;
        }

        foreach ($toolCalls as $toolCall) {
            $this->toolCalls[] = [
                'name' => $toolCall->function->name,
                'status' => 'calling',
            ];
        }

        $this->render();
    }

    protected function handleToolInputEnd(ChatGenerationChunk $chunk): void
    {
        // Tool input complete - update status
        foreach ($this->toolCalls as &$toolCall) {
            if ($toolCall['status'] === 'calling') {
                $toolCall['status'] = 'executing';
            }
        }

        unset($toolCall);

        $this->render();
    }

    protected function handleToolOutputEnd(ChatGenerationChunk $chunk): void
    {
        // Tool execution complete - update status
        foreach ($this->toolCalls as &$toolCall) {
            if ($toolCall['status'] === 'executing') {
                $toolCall['status'] = 'complete';
            }
        }

        unset($toolCall);

        // Always render tool call updates immediately (not throttled)
        $this->render();
    }

    /**
     * Render with throttling to prevent flickering during rapid updates.
     */
    protected function throttledRender(): void
    {
        $now = microtime(true);
        $timeSinceLastRender = $now - $this->lastRenderTime;

        // Only render if enough time has passed
        if ($timeSinceLastRender >= $this->renderThrottle) {
            $this->render();
            $this->lastRenderTime = $now;
        }
    }

    protected function handleSubmit(): void
    {
        $userInput = trim($this->inputBuffer);
        $this->inputBuffer = '';

        if (in_array(strtolower($userInput), ['exit', 'quit', 'q'], true)) {
            $this->quit();

            return;
        }

        if ($userInput === '') {
            return;
        }

        // Add user message to history
        $this->messages[] = [
            'role' => 'user',
            'content' => $userInput,
        ];

        // Auto-scroll to bottom when sending a message
        $this->scrollToBottom();

        // Immediately render to show cleared input and user message
        $this->render();

        // Start agent response
        $this->waitingForResponse = true;
        $this->streamingContent = '';

        // Render again to show "waiting for response" state
        $this->render();

        // Process agent response
        $this->processAgentResponse($userInput);
    }

    protected function processAgentResponse(string $userInput): void
    {
        try {
            $result = $this->agent->stream(messages: [new UserMessage($userInput)]);
            $fullResponse = '';

            // Stream response in real-time
            foreach ($result as $chunk) {
                // Handle tool calls in debug mode
                if ($this->debug) {
                    match ($chunk->type) {
                        ChunkType::ToolInputStart => $this->handleToolInputStart($chunk),
                        ChunkType::ToolInputEnd => $this->handleToolInputEnd($chunk),
                        ChunkType::ToolOutputEnd => $this->handleToolOutputEnd($chunk),
                        default => null,
                    };
                }

                if ($chunk->type === ChunkType::TextDelta && $chunk->contentSoFar !== '') {
                    $fullResponse = $chunk->contentSoFar;
                    $this->streamingContent = $chunk->contentSoFar;

                    // Auto-scroll to bottom during streaming if enabled
                    if ($this->autoScroll) {
                        $this->scrollOffset = 0;
                    }
                    // Throttle rendering to prevent flickering
                    $this->throttledRender();
                }

                if ($chunk->isFinal && $chunk->contentSoFar !== '') {
                    $fullResponse = $chunk->contentSoFar;
                    $this->streamingContent = $chunk->contentSoFar;
                    // Force render for final chunk (not throttled)
                    $this->render();
                }
            }

            // Add complete response to history
            $this->messages[] = [
                'role' => 'agent',
                'content' => $fullResponse ?: '(No response)',
            ];

            $this->waitingForResponse = false;
            $this->streamingContent = '';

            // Auto-scroll to bottom if enabled
            if ($this->autoScroll) {
                $this->scrollToBottom();
            }

            // Clear tool calls after response completes
            $this->toolCalls = [];

            // Reset render throttle timestamp
            $this->lastRenderTime = 0.0;

            // Re-render after response completes
            $this->prompt();
        } catch (Throwable $e) {
            // Clear tool calls on error
            $this->toolCalls = [];
            $this->messages[] = [
                'role' => 'error',
                'content' => 'Error: ' . $e->getMessage(),
            ];
            $this->waitingForResponse = false;
            $this->streamingContent = '';

            // Re-render after error
            $this->prompt();
        }
    }

    protected function quit(): void
    {
        static::terminal()->exit();
    }

    protected function getTerminalHeight(): int
    {
        if (function_exists('shell_exec') && ! in_array('shell_exec', explode(',', ini_get('disable_functions')), true)) {
            $height = (int) shell_exec('tput lines 2>/dev/null');

            if ($height > 0) {
                return $height;
            }
        }

        return 24;
    }
}
