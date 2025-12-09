<?php

declare(strict_types=1);

namespace Cortex\Console;

use Laravel\Prompts\Themes\Default\Renderer;
use Symfony\Component\Console\Helper\TableStyle;
use Laravel\Prompts\Output\BufferedConsoleOutput;
use Symfony\Component\Console\Helper\Table as SymfonyTable;

class MarkdownConverter
{
    /**
     * Maximum width for tables (will be set by renderer).
     */
    protected ?int $maxTableWidth = null;

    /**
     * Maximum width for code blocks (will be set by renderer).
     */
    protected ?int $maxCodeBlockWidth = null;

    public function __construct(
        protected Renderer $renderer,
    ) {}

    /**
     * Set the maximum width for tables.
     */
    public function setMaxTableWidth(int $width): void
    {
        $this->maxTableWidth = $width;
    }

    /**
     * Set the maximum width for code blocks.
     */
    public function setMaxCodeBlockWidth(int $width): void
    {
        $this->maxCodeBlockWidth = $width;
    }

    /**
     * Convert markdown to ANSI-formatted terminal text.
     */
    public function convert(string $markdown): string
    {
        // Convert tables first (before other formatting that might interfere)
        $markdown = $this->convertTables($markdown);

        // Convert code blocks (before inline formatting)
        $markdown = $this->convertCodeBlocks($markdown);

        // Convert inline code
        $markdown = $this->convertInlineCode($markdown);

        // Convert links
        $markdown = $this->convertLinks($markdown);

        // Convert bold (**text**)
        $markdown = $this->convertBold($markdown);

        // Convert italic (*text* or _text_)
        $markdown = $this->convertItalic($markdown);

        return $markdown;
    }

    /**
     * Convert markdown tables to Laravel Prompts table format.
     */
    protected function convertTables(string $text): string
    {
        // Match markdown tables: header row, separator row (|----|----|), data rows
        // Pattern matches:
        // - Header row: | col1 | col2 |
        // - Separator: |------|------| (with dashes, spaces, or colons)
        // - Data rows: | val1 | val2 | (one or more)
        return preg_replace_callback(
            '/^\|(.+)\|\s*\n\|[-\s|:]+\|\s*\n((?:\|.+\|\s*\n?)+)/m',
            function (array $matches): string {
                $tableOutput = $this->renderTable($matches[1], $matches[2]);

                // Wrap table in a special marker so renderer knows not to word-wrap it
                return "\n" . $tableOutput . "\n";
            },
            $text,
        );
    }

    /**
     * Render a markdown table using Symfony Table helper.
     */
    protected function renderTable(string $headerRow, string $dataRows): string
    {
        // Parse headers
        $headers = $this->parseTableRow($headerRow);

        // Parse data rows
        $rows = [];
        foreach (explode("\n", trim($dataRows)) as $row) {
            $row = trim($row);

            if ($row === '') {
                continue;
            }

            if ($row === '0') {
                continue;
            }

            if (! str_starts_with($row, '|')) {
                continue;
            }

            $rows[] = $this->parseTableRow($row);
        }

        if ($rows === []) {
            return $headerRow . "\n|" . str_repeat('-', 10) . "|\n" . $dataRows;
        }

        // Create table style matching Laravel Prompts
        $tableStyle = new TableStyle()
            ->setHorizontalBorderChars('─')
            ->setVerticalBorderChars('│', '│')
            ->setCellHeaderFormat($this->renderer->dim('<fg=default>%s</>'))
            ->setCellRowFormat('<fg=default>%s</>');

        if ($headers === []) {
            $tableStyle->setCrossingChars('┼', '', '', '', '┤', '┘</>', '┴', '└', '├', '<fg=gray>┌', '┬', '┐');
        } else {
            $tableStyle->setCrossingChars('┼', '<fg=gray>┌', '┬', '┐', '┤', '┘</>', '┴', '└', '├');
        }

        // Render table to buffered output
        $buffered = new BufferedConsoleOutput();

        $table = new SymfonyTable($buffered);
        $table->setHeaders($headers)
            ->setRows($rows)
            ->setStyle($tableStyle);

        // Set maximum width for each column if specified (to fit within chat area)
        // Note: $rows is guaranteed to be non-empty due to early return above
        if ($this->maxTableWidth !== null) {
            $numColumns = max(count($headers), count($rows[0]));

            if ($numColumns > 0) {
                // Calculate available width: maxTableWidth minus borders
                // Each column has 2 borders (left and right), plus start border
                // Formula: borders = (numColumns * 2) + 1 (start) + 1 (end) = numColumns * 2 + 2
                $borderWidth = ($numColumns * 2) + 2;
                $availableWidth = max(20, $this->maxTableWidth - $borderWidth);

                // Distribute width across columns (with minimum width per column)
                $minColumnWidth = 10;
                $columnWidth = max($minColumnWidth, (int) floor($availableWidth / $numColumns));

                // Set max width for each column
                for ($i = 0; $i < $numColumns; $i++) {
                    $table->setColumnMaxWidth($i, $columnWidth);
                }
            }
        }

        $table->render();

        // Convert buffered output to string with proper formatting
        $tableOutput = trim($buffered->content(), PHP_EOL);
        $tableLines = explode(PHP_EOL, $tableOutput);

        // Return formatted table lines
        return implode("\n", array_map(fn(string $line): string => ' ' . $line, $tableLines));
    }

    /**
     * Parse a markdown table row into an array of cells.
     *
     * @return array<int, string>
     */
    protected function parseTableRow(string $row): array
    {
        // Remove leading/trailing pipe, split by pipe, trim each cell
        $row = trim($row, '|');
        $cells = explode('|', $row);

        return array_map(trim(...), $cells);
    }

    /**
     * Convert code blocks (```code```) to formatted text.
     */
    protected function convertCodeBlocks(string $text): string
    {
        return preg_replace_callback(
            '/```(\w+)?\n(.*?)```/s',
            function (array $matches): string {
                // $matches[1] always exists (regex uses ? for optional), just check if non-empty
                $language = $matches[1];
                $code = trim($matches[2]);

                // Calculate available width for code content
                // Box borders: ┌─ (2) + header text + ─┐ (2) = variable
                // Code lines: │ (1) + space (1) + code + space (1) + │ (1) = code + 4
                // Bottom border: └─ (2) + dashes + ┘ (1) = variable

                // Calculate header text
                $headerText = 'Code' . ($language !== '' && $language !== '0' ? ' (' . $language . ')' : '');
                $headerTextWidth = mb_strwidth($headerText);

                // Get code lines
                $codeLines = explode("\n", $code);

                // Determine available widths
                // maxCodeBlockWidth is the total available width (including code block borders)
                // Code block format: │ (2) + space (1) + content + space (1) + │ (1) = content + 5
                // So content width = total width - 5
                $maxTotalWidth = $this->maxCodeBlockWidth;
                $maxContentWidth = $maxTotalWidth !== null
                    ? max(10, $maxTotalWidth - 5)
                    : null;

                // Wrap code lines if needed and find longest line
                $wrappedCodeLines = [];
                $maxCodeLineWidth = 0;

                foreach ($codeLines as $line) {
                    $lineWidth = mb_strwidth($line);

                    // Wrap if exceeds available content width
                    if ($maxContentWidth !== null && $lineWidth > $maxContentWidth) {
                        $wrapped = $this->mbWordwrap($line, $maxContentWidth, "\n", true);
                        $wrappedParts = explode("\n", $wrapped);
                        foreach ($wrappedParts as $part) {
                            $wrappedCodeLines[] = $part;
                            $maxCodeLineWidth = max($maxCodeLineWidth, mb_strwidth($part));
                        }
                    } else {
                        $wrappedCodeLines[] = $line;
                        $maxCodeLineWidth = max($maxCodeLineWidth, $lineWidth);
                    }
                }

                $codeLines = $wrappedCodeLines;

                // Calculate content width: use longest line (matching DrawsBoxes::box() longest() method)
                // The box width is determined by the longest content line
                $contentWidth = max($maxCodeLineWidth, $headerTextWidth);

                // If we have a max width constraint, ensure content doesn't exceed it
                // This ensures the total box width (content + 4) doesn't exceed maxTotalWidth
                if ($maxContentWidth !== null) {
                    $contentWidth = min($contentWidth, $maxContentWidth);
                }

                // Ensure minimum width
                $contentWidth = max($contentWidth, 10);

                // Format header border matching DrawsBoxes::box() pattern exactly
                // The box() method: width = longest(content lines), then
                // titleLabel = " {$title} " and dashes = width - titleLength + (titleLength > 0 ? 0 : 2)
                $titleLabel = $headerTextWidth > 0 ? sprintf(' %s ', $headerText) : '';
                // Calculate dashes to match box() method: width - titleLength + (titleLength > 0 ? 0 : 2)
                $topBorderDashes = $contentWidth - $headerTextWidth + ($headerTextWidth > 0 ? 0 : 2);
                $topBorder = str_repeat('─', $topBorderDashes);
                $headerBorder = $this->renderer->dim(' ┌') . $titleLabel . $this->renderer->dim($topBorder . '┐');

                // Format bottom border matching DrawsBoxes::box() pattern
                // Format: └ + dashes + ┘ where dashes = width + 2
                $bottomBorder = $this->renderer->dim(' └' . str_repeat('─', $contentWidth + 2) . '┘');

                return $headerBorder . "\n" .
                       $this->formatCodeLines($codeLines, $contentWidth) .
                       $bottomBorder;
            },
            $text,
        );
    }

    /**
     * Format code lines with indentation and color.
     * Matches DrawsBoxes::box() format: │ + space + padded_content + space + │
     *
     * @param array<int, string>|string $codeLines
     * @param int $contentWidth The content width (inside borders, matching box() method)
     */
    protected function formatCodeLines(array|string $codeLines, int $contentWidth): string
    {
        if (is_string($codeLines)) {
            $codeLines = explode("\n", $codeLines);
        }

        $formatted = [];

        foreach ($codeLines as $line) {
            // Pad line to content width (matching DrawsBoxes::box() pad() call)
            $paddedLine = $this->padCodeLine($line, $contentWidth);

            // Use dim/gray color for code, matching DrawsBoxes box format exactly
            // Format: │ + space + padded_content + space + │
            $formatted[] = $this->renderer->dim(' │') . ' ' . $this->renderer->gray($paddedLine) . ' ' . $this->renderer->dim('│');
        }

        return implode("\n", $formatted) . "\n";
    }

    /**
     * Pad a code line to the specified width (ignoring ANSI codes).
     * Similar to InteractsWithStrings::pad() but for code lines.
     */
    protected function padCodeLine(string $text, int $length): string
    {
        $plainText = $this->stripEscapeSequences($text);
        $textWidth = mb_strwidth($plainText);
        $rightPadding = str_repeat(' ', max(0, $length - $textWidth));

        return $text . $rightPadding;
    }

    /**
     * Strip ANSI escape sequences from text (matching InteractsWithStrings).
     */
    protected function stripEscapeSequences(string $text): string
    {
        // Strip ANSI escape sequences
        $text = preg_replace("/\e[^m]*m/", '', $text);

        // Strip Symfony named style tags
        $text = preg_replace("/<(info|comment|question|error)>(.*?)<\/\\1>/", '$2', (string) $text);

        // Strip Symfony inline style tags
        return preg_replace("/<(?:(?:[fb]g|options)=[a-z,;]+)+>(.*?)<\/>/i", '$1', (string) $text);
    }

    /**
     * Word wrap helper that handles multibyte characters.
     */
    protected function mbWordwrap(string $string, int $width = 75, string $break = "\n", bool $cut = false): string
    {
        if ($width <= 0) {
            return $string;
        }

        $result = '';
        $currentLine = '';
        $currentWidth = 0;

        $chars = mb_str_split($string);

        foreach ($chars as $char) {
            $charWidth = mb_strwidth($char);

            if ($char === "\n") {
                $result .= $currentLine . $break;
                $currentLine = '';
                $currentWidth = 0;
                continue;
            }

            if ($currentWidth + $charWidth > $width) {
                if ($cut) {
                    // Force cut at width
                    $result .= $currentLine . $break;
                    $currentLine = $char;
                    $currentWidth = $charWidth;
                } else {
                    // Try to break at word boundary
                    $lastSpace = mb_strrpos($currentLine, ' ');

                    if ($lastSpace !== false) {
                        $result .= mb_substr($currentLine, 0, $lastSpace) . $break;
                        $currentLine = mb_substr($currentLine, $lastSpace + 1) . $char;
                        $currentWidth = mb_strwidth($currentLine);
                    } else {
                        // No space found, force break
                        $result .= $currentLine . $break;
                        $currentLine = $char;
                        $currentWidth = $charWidth;
                    }
                }
            } else {
                $currentLine .= $char;
                $currentWidth += $charWidth;
            }
        }

        if ($currentLine !== '') {
            $result .= $currentLine;
        }

        return $result;
    }

    /**
     * Convert inline code (`code`) to formatted text with visible markers.
     */
    protected function convertInlineCode(string $text): string
    {
        return preg_replace_callback(
            '/`([^`]+)`/',
            function (array $matches): string {
                return $this->renderer->dim('`') .
                       $this->renderer->gray($matches[1]) .
                       $this->renderer->dim('`');
            },
            $text,
        );
    }

    /**
     * Convert markdown links [text](url) to formatted text with visible markers.
     */
    protected function convertLinks(string $text): string
    {
        return preg_replace_callback(
            '/\[([^\]]+)\]\(([^)]+)\)/',
            function (array $matches): string {
                $linkText = $matches[1];
                $url = $matches[2];

                // Show markdown syntax with styling: [text](url)
                return $this->renderer->dim('[') .
                       $this->renderer->underline($this->renderer->cyan($linkText)) .
                       $this->renderer->dim('](') .
                       $this->renderer->dim($url) .
                       $this->renderer->dim(')');
            },
            $text,
        );
    }

    /**
     * Convert bold markdown (**text**) to styled text with visible markers.
     */
    protected function convertBold(string $text): string
    {
        // Handle **bold** syntax - style the markers and make text bold
        // Match any characters except ** (two asterisks together)
        // This allows quotes, parentheses, and other special characters
        return preg_replace_callback(
            '/\*\*((?:(?!\*\*).)+)\*\*/',
            function (array $matches): string {
                return $this->renderer->dim('**') .
                       $this->renderer->bold($matches[1]) .
                       $this->renderer->dim('**');
            },
            $text,
        );
    }

    /**
     * Convert italic markdown (*text* or _text_) to styled text with visible markers.
     */
    protected function convertItalic(string $text): string
    {
        // Handle *italic* syntax (but not **bold**)
        $text = preg_replace_callback(
            '/(?<!\*)\*([^*]+)\*(?!\*)/',
            function (array $matches): string {
                return $this->renderer->dim('*') .
                       $this->renderer->italic($matches[1]) .
                       $this->renderer->dim('*');
            },
            $text,
        );

        // Handle _italic_ syntax
        return preg_replace_callback(
            '/_([^_]+)_/',
            function (array $matches): string {
                return $this->renderer->dim('_') .
                       $this->renderer->italic($matches[1]) .
                       $this->renderer->dim('_');
            },
            (string) $text,
        );
    }
}
