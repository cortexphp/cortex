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

        // Get terminal height to ensure exact output height
        $terminalHeight = Prompt::terminal()->lines();
        $headerHeight = 3; // ═ line, text line, ═ line
        $inputAreaHeight = 3; // ═ line, input line, ═ line
        $chatAreaHeight = $terminalHeight - $headerHeight - $inputAreaHeight;

        // Always draw header first - it stays fixed at the top
        $this->drawHeader($prompt);

        // Draw scrollable chat area (only this area scrolls) - ensure it's exactly chatAreaHeight lines
        $this->drawChatArea($prompt, $chatAreaHeight);

        // Always draw input area last - it stays fixed at the bottom
        $this->drawInputArea($prompt);

        // Ensure total output is exactly terminalHeight lines
        // Count lines in output (excluding final trailing newline)
        $outputLines = explode(PHP_EOL, rtrim($this->output, PHP_EOL));
        $currentHeight = count($outputLines);

        if ($currentHeight < $terminalHeight) {
            // Add blank lines to fill to exact terminal height
            $linesToAdd = $terminalHeight - $currentHeight;
            for ($i = 0; $i < $linesToAdd; $i++) {
                $this->line('');
            }
        } elseif ($currentHeight > $terminalHeight) {
            // Trim excess lines from the end (keep header and input, trim chat area)
            // This shouldn't happen if calculations are correct, but safety check
            $outputLines = array_slice($outputLines, 0, $terminalHeight);
            $this->output = implode(PHP_EOL, $outputLines) . PHP_EOL;
        }

        return $this->output;
    }

    protected function drawHeader(ChatPrompt $prompt): void
    {
        $agentName = $prompt->agent?->getName() ?? 'Unknown';
        $width = Prompt::terminal()->cols();

        $this->line(str_repeat('═', $width));
        $this->line('  Chatting with: ' . $this->cyan($agentName));
        $this->line(str_repeat('═', $width));
        // Don't add extra newline - it's accounted for in headerHeight
    }

    protected function drawChatArea(ChatPrompt $prompt, int $chatHeight): void
    {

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

        // Initialize markdown converter for formatting agent messages
        $markdownConverter = new MarkdownConverter($this);

        // Set maximum table width to fit within chat area
        // Account for box borders (4 chars) and prefix indentation
        $maxTableWidth = $contentWidth - $indentWidth;
        $markdownConverter->setMaxTableWidth($maxTableWidth);

        // Set maximum code block width to fit within chat area
        // Account for chat box borders (4 chars), prefix indentation, and code block's own borders (4 chars)
        // The code block content width will be maxCodeBlockWidth - 4 (for code block borders)
        $maxCodeBlockWidth = $contentWidth - $indentWidth;
        $markdownConverter->setMaxCodeBlockWidth($maxCodeBlockWidth);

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
            $alignedPrefix = $this->pad($prefix, $prefixWidth);

            // Convert markdown to ANSI for agent messages (this converts tables too)
            if ($role === 'agent') {
                $content = $markdownConverter->convert($content);
            }

            // Process content line by line, detecting and preserving rendered tables
            $allLines = explode("\n", $content);
            $contentLines = [];
            $inTable = false;
            $tableLines = [];

            foreach ($allLines as $line) {
                $trimmedLine = trim($line);

                // Check if this line is part of a table (starts with box drawing char)
                $isTableLine = $trimmedLine !== '' && $trimmedLine !== '0' && preg_match('/^[┌├└│┼┬┴┤┘┐─]/', $trimmedLine);

                if ($isTableLine) {
                    // Start or continue table
                    if (! $inTable) {
                        $inTable = true;
                        $tableLines = [];
                    }

                    $tableLines[] = $trimmedLine;
                } else {
                    // Not a table line
                    if ($inTable) {
                        // End of table - add all table lines with indentation
                        foreach ($tableLines as $tableLine) {
                            $contentLines[] = $this->pad('', $indentWidth) . $tableLine;
                        }

                        $inTable = false;
                        $tableLines = [];
                    }

                    // Process regular content line
                    if ($trimmedLine !== '' && $trimmedLine !== '0') {
                        // Word wrap this line
                        $plainContent = $this->stripEscapeSequences($trimmedLine);
                        $contentWrapWidth = $wrapWidth - $indentWidth;
                        $wrapped = $this->mbWordwrap($plainContent, $contentWrapWidth, "\n", true);
                        $wrappedLines = explode("\n", $wrapped);

                        // Reapply markdown formatting if needed
                        if ($role === 'agent') {
                            $wrappedLines = array_map($markdownConverter->convert(...), $wrappedLines);
                        }

                        $contentLines = array_merge($contentLines, $wrappedLines);
                    } else {
                        // Empty line
                        $contentLines[] = '';
                    }
                }
            }

            // Handle table at end of content
            if ($inTable && $tableLines !== []) {
                foreach ($tableLines as $tableLine) {
                    $contentLines[] = $this->pad('', $indentWidth) . $tableLine;
                }
            }

            foreach ($contentLines as $index => $line) {
                if ($index === 0) {
                    $lines[] = $alignedPrefix . ' ' . $line;
                } else {
                    // Indent continuation lines to align with content
                    $lines[] = $this->pad('', $indentWidth) . $line;
                }
            }

            $lines[] = ''; // Empty line between messages
        }

        // Show streaming content if available
        if ($prompt->waitingForResponse && $prompt->streamingContent !== '') {
            // Pad Agent prefix to align with other messages
            $agentPrefix = $this->cyan('Agent:');
            $alignedPrefix = $this->pad($agentPrefix, $prefixWidth);

            // Convert markdown to ANSI for streaming content
            $formattedContent = $markdownConverter->convert($prompt->streamingContent);

            // Word wrap streaming content (accounting for aligned prefix)
            // Strip ANSI for accurate width calculation
            $plainContent = $this->stripEscapeSequences($formattedContent);
            $contentWrapWidth = $wrapWidth - $indentWidth;
            $wrapped = $this->mbWordwrap($plainContent, $contentWrapWidth, "\n", true);
            $streamingLines = explode("\n", $wrapped);

            // Reapply markdown formatting to each wrapped line
            $streamingLines = array_map($markdownConverter->convert(...), $streamingLines);

            foreach ($streamingLines as $index => $line) {
                // Only add cursor to the last line
                $cursor = ($index === count($streamingLines) - 1) ? $this->dim('█') : '';

                if ($index === 0) {
                    $lines[] = $alignedPrefix . ' ' . $line . $cursor;
                } else {
                    // Indent continuation lines to align with content
                    $lines[] = $this->pad('', $indentWidth) . $line . $cursor;
                }
            }

            $lines[] = '';
        } elseif ($prompt->waitingForResponse) {
            // Pad Agent prefix to align with other messages
            $agentPrefix = $this->cyan('Agent:');
            $alignedPrefix = $this->pad($agentPrefix, $prefixWidth);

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
            // In scrolling scenario, maxScroll is always > 0, so we can simplify the check
            $hasBottomIndicator = $rawScrollOffset < $maxScroll;

            // Recalculate with actual indicators
            $availableHeight = $chatHeight - ($hasTopIndicator ? 1 : 0) - ($hasBottomIndicator ? 1 : 0);
            $maxScroll = max(0, $totalLines - $availableHeight);

            // Now clamp scroll offset to final maxScroll
            $scrollOffset = min($rawScrollOffset, $maxScroll);

            // Determine indicators: we need to check if we're at the edges
            // Start with assumption that we might show indicators
            $hasTopIndicator = $rawScrollOffset > 0;
            // In scrolling scenario, maxScroll is always > 0, so we can simplify the check
            $hasBottomIndicator = $rawScrollOffset < $maxScroll;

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
        // The box must be exactly chatHeight lines total (including 2 border lines)
        // So content inside box = chatHeight - 2
        $maxContentLines = $chatHeight - 2; // Subtract 2 for top and bottom borders

        // Build box content with scroll indicators
        $boxContentLines = [];

        // Add scroll indicator at top if scrolled up
        if ($hasTopIndicator) {
            $boxContentLines[] = $this->dim('▲ More messages above (↑/↓ to scroll, Home/End for top/bottom)');
        }

        // Calculate available space for messages (accounting for indicators)
        $availableForMessages = $maxContentLines - ($hasTopIndicator ? 1 : 0) - ($hasBottomIndicator ? 1 : 0);

        // When auto-scrolling (at bottom), ensure we show the latest lines including streaming content
        // displayLines already contains the correct slice based on scrollOffset, so we just need to ensure
        // we don't cut off the last line when there's a bottom indicator
        if (count($displayLines) > $availableForMessages) {
            // If we have more lines than available space, take the last availableForMessages lines
            // This ensures the latest streaming content (with cursor) is always visible
            $messageLines = array_slice($displayLines, -$availableForMessages);
        } else {
            $messageLines = $displayLines;
        }

        foreach ($messageLines as $line) {
            $boxContentLines[] = $line;
        }

        // Add scroll indicator at bottom if more content below
        // Note: When auto-scrolling (at bottom), hasBottomIndicator should be false, so this won't show
        if ($hasBottomIndicator) {
            $boxContentLines[] = $this->dim('▼ More messages below (↑/↓ to scroll, Home/End for top/bottom)');
        }

        // Ensure we have exactly maxContentLines (pad with empty lines if needed)
        while (count($boxContentLines) < $maxContentLines) {
            $boxContentLines[] = '';
        }

        // Trim to exact size if somehow we exceeded
        // This should only happen if displayLines calculation was wrong
        if (count($boxContentLines) > $maxContentLines) {
            // Always prioritize showing the last lines when streaming (to show cursor)
            // or when at bottom (to show latest content)
            if ($prompt->waitingForResponse || $prompt->autoScroll) {
                // Keep the last maxContentLines lines to ensure streaming cursor/latest content is visible
                $boxContentLines = array_slice($boxContentLines, -$maxContentLines);
            } else {
                // Normal case: trim from the beginning
                $boxContentLines = array_slice($boxContentLines, 0, $maxContentLines);
            }
        }

        $boxBody = implode(PHP_EOL, $boxContentLines);

        // Set minWidth to force box to use full terminal width
        // Box method uses min(minWidth, terminal->cols() - 6) and adds 4 chars for borders
        // So to fill terminal: minWidth should be terminal width - 6
        $this->minWidth = $terminalWidth - 6;

        // Draw box around chat area (box method will pad lines internally to fill width)
        // Box height will be exactly chatHeight (2 borders + maxContentLines content)
        $this->box(
            title: '',
            body: $boxBody,
            color: 'gray',
        );
    }

    protected function drawInputArea(ChatPrompt $prompt): void
    {
        $width = Prompt::terminal()->cols();
        // Don't add newline here - it's accounted for in inputAreaHeight calculation
        $this->line(str_repeat('═', $width));

        if ($prompt->waitingForResponse) {
            $this->line('  ' . $this->dim('Waiting for agent response...'));
        } else {
            // Use TypedValue's valueWithCursor for proper cursor display
            $terminalWidth = Prompt::terminal()->cols();
            $maxInputWidth = $terminalWidth - 10; // Account for "  You: " prefix
            $inputDisplay = $prompt->valueWithCursor($maxInputWidth);

            if ($prompt->value() === '') {
                // Show placeholder when empty
                $inputDisplay = $this->dim('Type your message...');
            }

            $this->line('  ' . $this->green('You:') . ' ' . $inputDisplay);
        }

        $this->line(str_repeat('═', $width));
    }
}
