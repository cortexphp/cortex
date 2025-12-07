<?php

declare(strict_types=1);

namespace Cortex\Console;

use Laravel\Prompts\Prompt;
use Laravel\Prompts\Themes\Default\Renderer;
use Laravel\Prompts\Themes\Default\Concerns\DrawsBoxes;

class ChatRenderer extends Renderer
{
    use DrawsBoxes;

    public function __invoke(ChatPrompt $prompt): string
    {
        $this->output = '';

        // Draw header
        $this->drawHeader($prompt);

        // Draw chat area
        $this->drawChatArea($prompt);

        // Draw input area
        $this->drawInputArea($prompt);

        return $this->output;
    }

    protected function drawHeader(ChatPrompt $prompt): void
    {
        $agentName = $prompt->agent?->getName() ?? 'Unknown';
        $width = 80;

        $this->line(str_repeat('═', $width));
        $this->line('  Chatting with: ' . $this->cyan($agentName));
        $this->line(str_repeat('═', $width));
        $this->newLine();
    }

    protected function drawChatArea(ChatPrompt $prompt): void
    {
        $chatHeight = $prompt->terminalHeight - 8; // Reserve space for header and input

        // Get terminal width and calculate content width
        $terminalWidth = Prompt::terminal()->cols();
        $contentWidth = $terminalWidth - 4; // Box adds 4 chars total (│ + space on each side + │)

        // Calculate prefix width for alignment (accounting for ANSI codes)
        $prefixWidth = max(
            mb_strwidth($this->stripEscapeSequences($this->green('You:'))),
            mb_strwidth($this->stripEscapeSequences($this->cyan('Agent:'))),
            mb_strwidth($this->stripEscapeSequences($this->red('Error:'))),
        );
        $indentWidth = $prefixWidth + 1; // Prefix width + space
        $wrapWidth = $contentWidth - $indentWidth; // Account for aligned prefix

        $lines = [];

        // Add messages, wrapping long lines
        foreach ($prompt->messages as $message) {
            $role = $message['role'];
            $content = $message['content'];

            $prefix = match ($role) {
                'user' => $this->green('You:'),
                'agent' => $this->cyan('Agent:'),
                'error' => $this->red('Error:'),
                default => '',
            };

            // Pad prefix to align content
            $plainPrefix = $this->stripEscapeSequences($prefix);
            $prefixPadding = str_repeat(' ', max(0, $prefixWidth - mb_strwidth($plainPrefix)));
            $alignedPrefix = $prefix . $prefixPadding;

            // Word wrap content to fill available box width (accounting for aligned prefix)
            $contentWrapWidth = $wrapWidth - $indentWidth;
            $wrapped = wordwrap($content, $contentWrapWidth, "\n", true);
            $contentLines = explode("\n", $wrapped);

            foreach ($contentLines as $index => $line) {
                if ($index === 0) {
                    $lines[] = $alignedPrefix . ' ' . $line;
                } else {
                    // Indent continuation lines to align with content
                    $lines[] = str_repeat(' ', $indentWidth) . $line;
                }
            }

            $lines[] = ''; // Empty line between messages
        }

        // Show streaming content if available
        if ($prompt->waitingForResponse && $prompt->streamingContent !== '') {
            // Pad Agent prefix to align with other messages
            $agentPrefix = $this->cyan('Agent:');
            $plainPrefix = $this->stripEscapeSequences($agentPrefix);
            $prefixPadding = str_repeat(' ', max(0, $prefixWidth - mb_strwidth($plainPrefix)));
            $alignedPrefix = $agentPrefix . $prefixPadding;

            // Word wrap streaming content (accounting for aligned prefix)
            $contentWrapWidth = $wrapWidth - $indentWidth;
            $wrapped = wordwrap($prompt->streamingContent, $contentWrapWidth, "\n", true);
            $streamingLines = explode("\n", $wrapped);

            foreach ($streamingLines as $index => $line) {
                // Only add cursor to the last line
                $cursor = ($index === count($streamingLines) - 1) ? $this->dim('█') : '';

                if ($index === 0) {
                    $lines[] = $alignedPrefix . ' ' . $line . $cursor;
                } else {
                    // Indent continuation lines to align with content
                    $lines[] = str_repeat(' ', $indentWidth) . $line . $cursor;
                }
            }

            $lines[] = '';
        } elseif ($prompt->waitingForResponse) {
            // Pad Agent prefix to align with other messages
            $agentPrefix = $this->cyan('Agent:');
            $plainPrefix = $this->stripEscapeSequences($agentPrefix);
            $prefixPadding = str_repeat(' ', max(0, $prefixWidth - mb_strwidth($plainPrefix)));
            $alignedPrefix = $agentPrefix . $prefixPadding;

            $lines[] = $alignedPrefix . ' ' . $this->dim('Thinking...');
            $lines[] = '';
        }

        // Show tool calls in debug mode
        if ($prompt->debug && $prompt->toolCalls !== []) {
            $lines[] = '';
            $lines[] = $this->yellow('🔧 Tool Calls:');
            foreach ($prompt->toolCalls as $toolCall) {
                $status = match ($toolCall['status']) {
                    'calling' => $this->dim('(calling)'),
                    'executing' => $this->yellow('(executing)'),
                    'complete' => $this->green('(complete)'),
                    default => '',
                };
                $lines[] = '  - ' . $this->cyan($toolCall['name']) . ' ' . $status;
            }

            $lines[] = '';
        }

        // Apply scroll offset
        $totalLines = count($lines);

        // First, determine if scrolling is needed at all
        $needsScrolling = $totalLines > $chatHeight;

        if (! $needsScrolling) {
            // All content fits, no scrolling needed
            $startIndex = 0;
            $displayLines = array_slice($lines, 0, $totalLines);
            $hasTopIndicator = false;
            $hasBottomIndicator = false;
        } else {
            // We need scrolling - determine indicators iteratively
            // Start with assumption that we might show both indicators
            $availableHeight = $chatHeight - 2;
            $maxScroll = max(0, $totalLines - $availableHeight);

            // Use the raw scroll offset (don't clamp yet) to determine indicators
            $rawScrollOffset = max(0, $prompt->scrollOffset);
            $hasTopIndicator = $rawScrollOffset > 0;
            $hasBottomIndicator = $rawScrollOffset < $maxScroll && $maxScroll > 0;

            // Recalculate with actual indicators
            $availableHeight = $chatHeight - ($hasTopIndicator ? 1 : 0) - ($hasBottomIndicator ? 1 : 0);
            $maxScroll = max(0, $totalLines - $availableHeight);

            // Now clamp scroll offset to final maxScroll
            $scrollOffset = min($rawScrollOffset, $maxScroll);

            // Determine indicators: we need to check if we're at the edges
            // Start with assumption that we might show indicators
            $hasTopIndicator = $rawScrollOffset > 0;
            $hasBottomIndicator = $rawScrollOffset < $maxScroll && $maxScroll > 0;

            // Recalculate with indicators
            $finalAvailableHeight = $chatHeight - ($hasTopIndicator ? 1 : 0) - ($hasBottomIndicator ? 1 : 0);
            $finalMaxScroll = max(0, $totalLines - $finalAvailableHeight);
            $scrollOffset = min($rawScrollOffset, $finalMaxScroll);

            // Now check if we're actually at the edges after clamping
            $isAtTop = $scrollOffset === $finalMaxScroll && $finalMaxScroll > 0;
            $isAtBottom = $scrollOffset === 0;

            // Hide indicators if at edges
            if ($isAtTop) {
                $hasTopIndicator = false;
            }

            if ($isAtBottom) {
                $hasBottomIndicator = false;
            }

            // Recalculate one more time with final indicator state
            $finalAvailableHeight = $chatHeight - ($hasTopIndicator ? 1 : 0) - ($hasBottomIndicator ? 1 : 0);
            $finalMaxScroll = max(0, $totalLines - $finalAvailableHeight);
            $scrollOffset = min($scrollOffset, $finalMaxScroll);

            // Calculate start index - when at top (scrollOffset = maxScroll), startIndex should be 0
            $startIndex = max(0, $totalLines - $finalAvailableHeight - $scrollOffset);
            $displayLines = array_slice($lines, $startIndex, $finalAvailableHeight);

            // Use final values
            $availableHeight = $finalAvailableHeight;
            $maxScroll = $finalMaxScroll;
        }

        // Prepare box content
        $boxBody = '';

        // Add scroll indicator at top if scrolled up
        if ($hasTopIndicator) {
            $boxBody .= $this->dim('▲ More messages above (↑/↓ to scroll, Home/End for top/bottom)') . PHP_EOL;
        }

        // Add display lines
        foreach ($displayLines as $line) {
            $boxBody .= $line . PHP_EOL;
        }

        // Add scroll indicator at bottom if more content below
        if ($hasBottomIndicator) {
            $boxBody .= $this->dim('▼ More messages below (↑/↓ to scroll, Home/End for top/bottom)') . PHP_EOL;
        }

        // Remove trailing newline
        $boxBody = rtrim($boxBody, PHP_EOL);

        // Set minWidth to force box to use full terminal width
        // Box method uses min(minWidth, terminal->cols() - 6) and adds 4 chars for borders
        // So to fill terminal: minWidth should be terminal width - 6
        $this->minWidth = $terminalWidth - 6;

        // Draw box around chat area (box method will pad lines internally to fill width)
        $this->box(
            title: '',
            body: $boxBody ?: ' ',
            color: 'gray',
        );

        // Fill remaining space if needed
        $boxHeight = count(explode(PHP_EOL, $boxBody)) + 2; // +2 for top and bottom borders
        $remainingLines = $chatHeight - $boxHeight;
        for ($i = 0; $i < $remainingLines; $i++) {
            $this->newLine();
        }
    }

    protected function drawInputArea(ChatPrompt $prompt): void
    {
        $width = 80;
        $this->newLine();
        $this->line(str_repeat('═', $width));

        if ($prompt->waitingForResponse) {
            $this->line('  ' . $this->dim('Waiting for agent response...'));
        } else {
            $inputDisplay = $prompt->inputBuffer !== ''
                ? $prompt->inputBuffer
                : $this->dim('Type your message...');
            $this->line('  ' . $this->green('You:') . ' ' . $inputDisplay . ($prompt->inputBuffer !== '' ? $this->dim('█') : ''));
        }

        $this->line(str_repeat('═', $width));
    }
}
