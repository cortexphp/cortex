<?php

declare(strict_types=1);

namespace Cortex\Support\Events\Subscribers\Otel;

interface GenAiAttributes
{
    public const string SYSTEM = 'gen_ai.system';

    public const string PROVIDER_NAME = 'gen_ai.provider.name';

    public const string OPERATION_NAME = 'gen_ai.operation.name';

    public const string REQUEST_MODEL = 'gen_ai.request.model';

    public const string RESPONSE_MODEL = 'gen_ai.response.model';

    public const string REQUEST_MAX_TOKENS = 'gen_ai.request.max_tokens';

    public const string REQUEST_TEMPERATURE = 'gen_ai.request.temperature';

    public const string USAGE_INPUT_TOKENS = 'gen_ai.usage.input_tokens';

    public const string USAGE_OUTPUT_TOKENS = 'gen_ai.usage.output_tokens';

    public const string INPUT_MESSAGES = 'gen_ai.input.messages';

    public const string OUTPUT_MESSAGES = 'gen_ai.output.messages';

    public const string AGENT_ID = 'gen_ai.agent.id';

    public const string AGENT_NAME = 'gen_ai.agent.name';

    public const string AGENT_DESCRIPTION = 'gen_ai.agent.description';

    public const string CONVERSATION_ID = 'gen_ai.conversation.id';

    public const string TOOL_NAME = 'gen_ai.tool.name';

    public const string TOOL_CALL_ID = 'gen_ai.tool.call.id';

    public const string TOOL_CALL_ARGUMENTS = 'gen_ai.tool.call.arguments';

    public const string TOOL_CALL_RESULT = 'gen_ai.tool.call.result';

    public const string TOOL_DEFINITIONS = 'gen_ai.tool.definitions';
}
