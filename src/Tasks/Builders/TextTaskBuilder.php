<?php

declare(strict_types=1);

namespace Cortex\Tasks\Builders;

use Cortex\Facades\LLM;
use InvalidArgumentException;
use Cortex\Contracts\Pipeable;
use Cortex\Tasks\Contracts\Task;
use Cortex\Tasks\TextOutputTask;
use Cortex\Contracts\OutputParser;
use Cortex\Tasks\Contracts\TaskBuilder;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\OutputParsers\StringOutputParser;
use Cortex\Tasks\Builders\Concerns\BuildsTasks;

class TextTaskBuilder implements TaskBuilder, Pipeable
{
    use BuildsTasks;

    public function build(): Task
    {
        if ($this->messages === []) {
            if ($this->userMessage === null) {
                throw new InvalidArgumentException('Task user message is required');
            }

            $messages = [];

            if ($this->system !== null) {
                $messages[] = new SystemMessage($this->system);
            }

            $messages[] = new UserMessage($this->userMessage);

            $this->messages = $messages;
        }

        return new TextOutputTask(
            name: $this->name,
            llm: $this->llm ?? LLM::provider(),
            messages: $this->messages,
            description: $this->description,
            outputParser: $this->getOutputParser(),
            initialPromptVariables: $this->initialPromptVariables,
            tools: $this->tools,
            toolChoice: $this->toolChoice,
            maxIterations: $this->maxIterations,
        );
    }

    protected function defaultOutputParser(): OutputParser
    {
        return new StringOutputParser();
    }
}
