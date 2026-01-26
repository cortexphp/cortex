<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Skills\SkillRegistry;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\JsonSchema\Types\ObjectSchema;

class ListSkillsTool extends AbstractTool
{
    public function __construct(
        protected SkillRegistry $registry,
    ) {}

    public function name(): string
    {
        return 'list_skills';
    }

    public function description(): string
    {
        return 'List all available skills with their names and descriptions. Use this to discover what skills are available before reading or using them.';
    }

    public function schema(): ObjectSchema
    {
        return Schema::object();
    }

    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        $summaries = $this->registry->summaries();

        if ($summaries === []) {
            return 'No skills are currently registered.';
        }

        return [
            'count' => count($summaries),
            'skills' => $summaries,
        ];
    }
}
