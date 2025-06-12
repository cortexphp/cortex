<?php

declare(strict_types=1);

namespace Cortex\OutputParsers;

use Cortex\LLM\Data\ToolCall;
use Cortex\LLM\Data\ChatGeneration;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Exceptions\OutputParserException;

class JsonOutputToolsParser extends AbstractOutputParser
{
    public function __construct(
        protected ?string $key = null,
        protected bool $singleToolCall = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function parse(ChatGeneration|ChatGenerationChunk|string $output): array
    {
        if (is_string($output)) {
            throw OutputParserException::failed('Invalid input. Expected a ChatGeneration or ChatGenerationChunk, received: ' . gettype($output));
        }

        if ($output instanceof ChatGenerationChunk && ! $output->isFinal) {
            throw OutputParserException::failed('Cannot parse non-final chunk of streaming output.');
        }

        if ($output->message->toolCalls === null || $output->message->toolCalls->isEmpty()) {
            throw OutputParserException::failed('Invalid input. Expected a message with tool calls.');
        }

        if ($this->singleToolCall && $output->message->toolCalls->containsOneItem()) {
            return $output->message->toolCalls->first()->function->arguments;
        }

        if ($this->key !== null) {
            $toolCall = $output->message->toolCalls->findByName($this->key);

            if ($toolCall === null) {
                throw OutputParserException::failed('Tool call not found.');
            }

            return $toolCall->function->arguments;
        }

        // @phpstan-ignore return.type
        return $output->message->toolCalls
            ->mapWithKeys(fn(ToolCall $call) => [
                $call->function->name => $call->function->arguments,
            ])
            ->toArray();
    }
}
