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

                // Format code block with background color
                return $this->renderer->dim('┌─ Code' . ($language !== '' && $language !== '0' ? ' (' . $language . ')' : '') . ' ─┐') . "\n" .
                       $this->formatCodeLines($code) .
                       $this->renderer->dim('└' . str_repeat('─', 20) . '┘');
            },
            $text,
        );
    }

    /**
     * Format code lines with indentation and color.
     */
    protected function formatCodeLines(string $code): string
    {
        $lines = explode("\n", $code);
        $formatted = [];

        foreach ($lines as $line) {
            // Use dim/gray color for code, with indentation
            $formatted[] = $this->renderer->dim('│ ') . $this->renderer->gray($line);
        }

        return implode("\n", $formatted) . "\n";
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
