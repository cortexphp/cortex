<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Override;
use Cortex\Cortex;
use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\Skills\SkillRegistry;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\Tools\ToolKits\SkillToolKit;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Agents\Middleware\SkillMiddleware;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Agents\Contracts\BeforePromptMiddleware;

class SkillsAgent extends AbstractAgentBuilder
{
    protected ?SkillRegistry $registry = null;

    protected ?SkillToolKit $toolkit = null;

    /**
     * @var array<int, string>
     */
    protected array $autoActivateSkills = [];

    public function __construct(
        protected ?string $skillsDirectory = null,
        protected ?LLM $llm = null,
    ) {}

    public static function id(): string
    {
        return 'skills_agent';
    }

    public function name(): ?string
    {
        return 'Skills Agent';
    }

    public function description(): ?string
    {
        return 'An agent that can discover, read, and use skills from SKILL.md files to accomplish tasks.';
    }

    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string
    {
        return Cortex::prompt([
            new SystemMessage(
                <<<'INSTRUCTIONS'
                    You are a helpful assistant with access to skills that provide specialized instructions for various tasks.

                    ## Available Tools

                    You have access to the following skill-related tools:
                    - `list_skills`: List all available skills with their names and descriptions
                    - `read_skill`: Read a skill's full instructions by name
                    - `use_skill`: Activate a skill to follow its instructions

                    ## How to Use Skills

                    1. When the user asks for help with a task, first use `list_skills` to see what skills are available
                    2. If a relevant skill exists, use `read_skill` to understand its instructions
                    3. Use `use_skill` to activate the skill and follow its instructions to complete the task
                    4. If no relevant skill exists, help the user with your general knowledge

                    ## Guidelines

                    - Always check available skills before attempting a task that might have a specialized skill
                    - Follow skill instructions carefully when a skill is activated
                    - Be transparent about which skill you're using to help the user
                    - If a skill's instructions conflict with the user's request, clarify with the user
                    INSTRUCTIONS,
            ),
        ]);
    }

    public function llm(): LLM|string|null
    {
        return $this->llm ?? Cortex::llm('lmstudio', 'openai/gpt-oss-20b')->ignoreFeatures();
    }

    #[Override]
    public function tools(): array|ToolKit
    {
        return $this->getToolkit();
    }

    /**
     * @return array<int, BeforePromptMiddleware>
     */
    #[Override]
    public function middleware(): array
    {
        return [
            new SkillMiddleware($this->getRegistry(), $this->autoActivateSkills),
        ];
    }

    #[Override]
    public function maxSteps(): int
    {
        return 10;
    }

    /**
     * Set the skills directory to load skills from.
     */
    public function withSkillsDirectory(string $directory): self
    {
        $this->skillsDirectory = $directory;
        $this->registry = null;
        $this->toolkit = null;

        return $this;
    }

    /**
     * Set a custom skill registry.
     */
    public function withRegistry(SkillRegistry $registry): self
    {
        $this->registry = $registry;
        $this->toolkit = null;

        return $this;
    }

    /**
     * Set skills to automatically activate.
     *
     * @param array<int, string> $skillNames
     */
    public function withAutoActivateSkills(array $skillNames): self
    {
        $this->autoActivateSkills = $skillNames;

        return $this;
    }

    /**
     * Set the LLM to use.
     */
    public function withLLM(LLM|string $llm): self
    {
        $this->llm = is_string($llm) ? Cortex::llm($llm) : $llm;

        return $this;
    }

    /**
     * Get the skill registry, creating it if necessary.
     */
    protected function getRegistry(): SkillRegistry
    {
        if ($this->registry === null) {
            $this->registry = new SkillRegistry();

            if ($this->skillsDirectory !== null) {
                $this->registry->registerFromDirectory($this->skillsDirectory);
            }
        }

        return $this->registry;
    }

    /**
     * Get the skill toolkit, creating it if necessary.
     */
    protected function getToolkit(): SkillToolKit
    {
        if ($this->toolkit === null) {
            $this->toolkit = new SkillToolKit($this->getRegistry());
        }

        return $this->toolkit;
    }
}
