<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Skills\SkillRegistry;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class UseSkillTool extends AbstractTool
{
    /**
     * Context key for storing active skills.
     */
    public const string ACTIVE_SKILLS_KEY = 'active_skills';

    public function __construct(
        protected SkillRegistry $registry,
    ) {}

    public function name(): string
    {
        return 'use_skill';
    }

    public function description(): string
    {
        return "Activate a skill to use its instructions. The skill's instructions will be added to the conversation context. Use read_skill first to understand what the skill does.";
    }

    public function schema(): ObjectSchema
    {
        return Schema::object()->properties(
            Schema::string('name')
                ->description('The name of the skill to activate')
                ->required(),
        );
    }

    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        /** @var array<string, mixed> $arguments */
        $arguments = $this->getArguments($toolCall);

        if ($arguments !== []) {
            $this->schema()->validate($arguments);
        }

        /** @var string $name */
        $name = $arguments['name'];

        if (! $this->registry->has($name)) {
            return sprintf('Skill not found: %s. Use list_skills to see available skills.', $name);
        }

        $skill = $this->registry->get($name);

        // Store the active skill in the runtime context
        if ($config !== null) {
            /** @var array<string, bool> $activeSkills */
            $activeSkills = $config->context->get(self::ACTIVE_SKILLS_KEY, []);
            $activeSkills[$name] = true;
            $config->context->set(self::ACTIVE_SKILLS_KEY, $activeSkills);
        }

        return [
            'activated' => true,
            'name' => $skill->name,
            'description' => $skill->description,
            'instructions' => $skill->instructions,
            'message' => sprintf('Skill "%s" has been activated. Follow the instructions provided.', $name),
        ];
    }
}
