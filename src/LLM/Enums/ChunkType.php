<?php

declare(strict_types=1);

namespace Cortex\LLM\Enums;

enum ChunkType: string
{
    /**
     * Indicates the beginning of a new message with metadata.
     */
    case MessageStart = 'message_start';

    /**
     * Indicates the completion of a message.
     */
    case MessageEnd = 'message_end';

    /**
     * Indicates the beginning of a text block.
     * It should not contain any content, the following delta chunks will contain the content.
     */
    case TextStart = 'text_start';

    /**
     * Contains incremental text content for the text block.
     */
    case TextDelta = 'text_delta';

    /**
     * Indicates the completion of a text block.
     */
    case TextEnd = 'text_end';

    /**
     * Reasoning content is streamed using a start/delta/end pattern with unique IDs for each reasoning block.
     */
    case ReasoningStart = 'reasoning_start';

    /**
     * Contains incremental reasoning content for the reasoning block.
     */
    case ReasoningDelta = 'reasoning_delta';

    /**
     * Indicates the completion of a reasoning block.
     */
    case ReasoningEnd = 'reasoning_end';

    /**
     * References to documents or files.
     */
    case SourceDocument = 'source_document';

    /**
     * The file parts contain references to files with their media type.
     */
    case File = 'file';

    /**
     * Indicates the beginning of tool input streaming.
     */
    case ToolInputStart = 'tool_input_start';

    /**
     * Incremental chunks of tool input as it's being generated.
     */
    case ToolInputDelta = 'tool_input_delta';

    /**
     * Indicates that tool input is complete and ready for execution.
     */
    case ToolInputEnd = 'tool_input_end';

    /**
     * Contains the result of tool execution.
     */
    case ToolOutputEnd = 'tool_output_end';

    /**
     * Indicates the beginning of a run.
     */
    case RunStart = 'run_start';

    /**
     * Indicates the end of a run.
     */
    case RunEnd = 'run_end';

    /**
     * A part indicating the start of a step.
     */
    case StepStart = 'step_start';

    /**
     * A part indicating that a step (i.e., one LLM API call) has been completed.
     */
    case StepEnd = 'step_end';

    /**
     * Indicates that an error occurred during streaming.
     */
    case Error = 'error';

    case Custom = 'custom';

    case ChatModelStart = 'chat_model_start';

    case ChatModelEnd = 'chat_model_end';

    case OutputParserStart = 'output_parser_start';

    case OutputParserEnd = 'output_parser_end';

    case OutputParserError = 'output_parser_error';

    public function isText(): bool
    {
        return match ($this) {
            self::TextStart, self::TextDelta, self::TextEnd => true,
            default => false,
        };
    }

    public function isReasoning(): bool
    {
        return match ($this) {
            self::ReasoningStart, self::ReasoningDelta, self::ReasoningEnd => true,
            default => false,
        };
    }

    public function isOperational(): bool
    {
        return in_array($this, [
            self::RunStart,
            self::RunEnd,
            self::StepStart,
            self::StepEnd,
            self::MessageStart,
            self::MessageEnd,
        ], true);
    }

    public function isToolCall(): bool
    {
        return match ($this) {
            self::ToolInputStart,
            self::ToolInputDelta,
            self::ToolInputEnd,
            self::ToolOutputEnd => true,
            default => false,
        };
    }

    public function isStart(): bool
    {
        return match ($this) {
            self::MessageStart,
            self::TextStart,
            self::ReasoningStart,
            self::ToolInputStart,
            self::RunStart,
            self::ChatModelStart,
            self::StepStart => true,
            default => false,
        };
    }

    public function isEnd(): bool
    {
        return match ($this) {
            self::MessageEnd,
            self::TextEnd,
            self::ReasoningEnd,
            self::ToolInputEnd,
            self::ToolOutputEnd,
            self::RunEnd,
            self::ChatModelEnd,
            self::StepEnd => true,
            default => false,
        };
    }
}
