<?php

declare(strict_types=1);

namespace Cortex\AGUI\Enums;

enum EventType: string
{
    case TextMessageStart = 'TEXT_MESSAGE_START';
    case TextMessageContent = 'TEXT_MESSAGE_CONTENT';
    case TextMessageEnd = 'TEXT_MESSAGE_END';
    case TextMessageChunk = 'TEXT_MESSAGE_CHUNK';
    case ThinkingTextMessageStart = 'THINKING_TEXT_MESSAGE_START';
    case ThinkingTextMessageContent = 'THINKING_TEXT_MESSAGE_CONTENT';
    case ThinkingTextMessageEnd = 'THINKING_TEXT_MESSAGE_END';
    case ToolCallStart = 'TOOL_CALL_START';
    case ToolCallArgs = 'TOOL_CALL_ARGS';
    case ToolCallEnd = 'TOOL_CALL_END';
    case ToolCallChunk = 'TOOL_CALL_CHUNK';
    case ToolCallResult = 'TOOL_CALL_RESULT';
    case ThinkingStart = 'THINKING_START';
    case ThinkingEnd = 'THINKING_END';
    case StateSnapshot = 'STATE_SNAPSHOT';
    case StateDelta = 'STATE_DELTA';
    case MessagesSnapshot = 'MESSAGES_SNAPSHOT';
    case ActivitySnapshot = 'ACTIVITY_SNAPSHOT';
    case ActivityDelta = 'ACTIVITY_DELTA';
    case Raw = 'RAW';
    case Custom = 'CUSTOM';
    case RunStarted = 'RUN_STARTED';
    case RunFinished = 'RUN_FINISHED';
    case RunError = 'RUN_ERROR';
    case StepStarted = 'STEP_STARTED';
    case StepFinished = 'STEP_FINISHED';
}
