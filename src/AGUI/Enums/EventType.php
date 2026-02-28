<?php

declare(strict_types=1);

namespace Cortex\AGUI\Enums;

enum EventType: string
{
    /** Signals the start of an agent run. */
    case RunStarted = 'RUN_STARTED';

    /** Signals the successful completion of an agent run. */
    case RunFinished = 'RUN_FINISHED';

    /** Signals an error during an agent run. */
    case RunError = 'RUN_ERROR';

    /** Signals the start of a step within an agent run. */
    case StepStarted = 'STEP_STARTED';

    /** Signals the completion of a step within an agent run. */
    case StepFinished = 'STEP_FINISHED';

    /** Signals the start of a text message. */
    case TextMessageStart = 'TEXT_MESSAGE_START';

    /** Represents a chunk of content in a streaming text message. */
    case TextMessageContent = 'TEXT_MESSAGE_CONTENT';

    /** Signals the end of a text message. */
    case TextMessageEnd = 'TEXT_MESSAGE_END';

    /** Convenience event that expands to Start → Content → End automatically. */
    case TextMessageChunk = 'TEXT_MESSAGE_CHUNK';

    /** Signals the start of a tool call. */
    case ToolCallStart = 'TOOL_CALL_START';

    /** Represents a chunk of argument data for a tool call. */
    case ToolCallArgs = 'TOOL_CALL_ARGS';

    /** Signals the end of a tool call. */
    case ToolCallEnd = 'TOOL_CALL_END';

    /** Convenience event that expands to Start → Args → End automatically. */
    case ToolCallChunk = 'TOOL_CALL_CHUNK';

    /** Provides the result of a tool call execution. */
    case ToolCallResult = 'TOOL_CALL_RESULT';

    /** Marks the start of reasoning. */
    case ReasoningStart = 'THINKING_START';

    /** Marks the end of reasoning. */
    case ReasoningEnd = 'THINKING_END';

    /** Signals the start of a reasoning message. */
    case ReasoningMessageStart = 'THINKING_TEXT_MESSAGE_START';

    /** Represents a chunk of content in a streaming reasoning message. */
    case ReasoningMessageContent = 'THINKING_TEXT_MESSAGE_CONTENT';

    /** Signals the end of a reasoning message. */
    case ReasoningMessageEnd = 'THINKING_TEXT_MESSAGE_END';

    /** A convenience event to auto start/close reasoning messages. */
    case ReasoningMessageChunk = 'THINKING_TEXT_MESSAGE_CHUNK';

    /** Provides a complete snapshot of an agent’s state. */
    case StateSnapshot = 'STATE_SNAPSHOT';

    /** Provides a partial update to an agent’s state using JSON Patch. */
    case StateDelta = 'STATE_DELTA';

    /** Provides a snapshot of all messages in a conversation. */
    case MessagesSnapshot = 'MESSAGES_SNAPSHOT';

    /** Delivers a complete snapshot of an activity message. */
    case ActivitySnapshot = 'ACTIVITY_SNAPSHOT';

    /** Applies incremental updates to an existing activity using JSON Patch operations. */
    case ActivityDelta = 'ACTIVITY_DELTA';

    /** Used to pass through events from external systems. */
    case Raw = 'RAW';

    /** Used for application-specific custom events. */
    case Custom = 'CUSTOM';
}
