<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Skills\SkillRegistry;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class ReadSkillTool extends AbstractTool
{
    public function __construct(
        protected SkillRegistry $registry,
    ) {}

    public function name(): string
    {
        return 'read_skill';
    }

    public function description(): string
    {
        return "Read a skill's full instructions by name. Use this to get the complete content of a skill before following its instructions.";
    }

    public function schema(): ObjectSchema
    {
        return Schema::object()->properties(
            Schema::string('name')
                ->description('The name of the skill to read')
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

        return [
            'name' => $skill->name,
            'description' => $skill->description,
            'instructions' => $skill->instructions,
            'path' => $skill->path,
        ];
    }
}
