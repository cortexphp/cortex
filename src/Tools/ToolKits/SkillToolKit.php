<?php

declare(strict_types=1);

namespace Cortex\Tools\ToolKits;

use Cortex\Contracts\ToolKit;
use Cortex\Skills\SkillLoader;
use Cortex\Skills\SkillRegistry;
use Cortex\Tools\Prebuilt\FetchUrlTool;
use Cortex\Tools\Prebuilt\UseSkillTool;
use Cortex\Tools\Prebuilt\ReadSkillTool;
use Cortex\Tools\Prebuilt\ListSkillsTool;

class SkillToolKit implements ToolKit
{
    protected SkillRegistry $registry;

    /**
     * Create a new SkillToolKit instance.
     *
     * @param SkillRegistry|string $registry A SkillRegistry instance or a directory path to load skills from
     * @param string $pattern The filename pattern to match when loading from a directory
     */
    public function __construct(
        SkillRegistry|string $registry,
        protected string $pattern = 'SKILL.md',
    ) {
        if (is_string($registry)) {
            $this->registry = new SkillRegistry(new SkillLoader())
                ->registerFromDirectory($registry, $this->pattern);
        } else {
            $this->registry = $registry;
        }
    }

    /**
     * Get the skill registry.
     */
    public function getRegistry(): SkillRegistry
    {
        return $this->registry;
    }

    /**
     * @return array<int, \Cortex\LLM\Contracts\Tool>
     */
    public function getTools(): array
    {
        return [
            new ListSkillsTool($this->registry),
            new ReadSkillTool($this->registry),
            new UseSkillTool($this->registry),
            new FetchUrlTool(),
        ];
    }
}
