<?php

declare(strict_types=1);

namespace Cortex\Tasks;

use Override;
use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Enums\ToolChoice;
use Cortex\Contracts\OutputParser;
use Cortex\LLM\Data\Messages\MessageCollection;

class TextOutputTask extends AbstractTask
{
    /**
     * @param MessageCollection|array<int, \Cortex\LLM\Contracts\Message> $messages
     * @param array<string, mixed> $initialPromptVariables
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     */
    public function __construct(
        protected string $name,
        protected LLM $llm,
        protected MessageCollection|array $messages,
        protected ?string $description = null,
        protected ?OutputParser $outputParser = null,
        protected array $initialPromptVariables = [],
        protected array $tools = [],
        protected ToolChoice|string $toolChoice = ToolChoice::Auto,
        protected int $maxIterations = 1,
    ) {
        parent::__construct($initialPromptVariables);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    #[Override]
    public function messages(): MessageCollection
    {
        return is_array($this->messages)
            ? new MessageCollection($this->messages)
            : $this->messages;
    }

    /**
     * @return array<int, \Cortex\LLM\Contracts\Tool|\Closure|string>
     */
    public function tools(): array
    {
        return $this->tools;
    }

    #[Override]
    public function llm(): LLM
    {
        $llm = $this->llm;

        if ($this->tools() !== []) {
            return $llm->withTools($this->tools(), $this->toolChoice);
        }

        return $llm;
    }

    #[Override]
    public function outputParser(): ?OutputParser
    {
        return $this->outputParser;
    }
}
