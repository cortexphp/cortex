<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Override;
use Cortex\Skills\SkillRegistry;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Tools\Prebuilt\UseSkillTool;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Agents\Contracts\BeforePromptMiddleware;

class SkillMiddleware extends AbstractMiddleware implements BeforePromptMiddleware
{
    /**
     * @param SkillRegistry $registry The skill registry to use
     * @param array<int, string> $autoActivateSkills Skills to automatically activate
     */
    public function __construct(
        protected SkillRegistry $registry,
        protected array $autoActivateSkills = [],
    ) {}

    #[Override]
    public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        // Get active skills from context (set by UseSkillTool)
        /** @var array<string, bool> $activeSkills */
        $activeSkills = $config->context->get(UseSkillTool::ACTIVE_SKILLS_KEY, []);

        // Merge with auto-activated skills
        foreach ($this->autoActivateSkills as $skillName) {
            if ($this->registry->has($skillName)) {
                $activeSkills[$skillName] = true;
            }
        }

        // If no active skills, pass through
        if ($activeSkills === []) {
            return $next($payload, $config);
        }

        // Build skill instructions to inject
        $skillInstructions = $this->buildSkillInstructions(array_keys($activeSkills));

        if ($skillInstructions === '') {
            return $next($payload, $config);
        }

        // Inject skill instructions into the payload
        $payload = $this->injectSkillInstructions($payload, $skillInstructions);

        return $next($payload, $config);
    }

    /**
     * Build the skill instructions string from active skills.
     *
     * @param array<int, string> $skillNames
     */
    protected function buildSkillInstructions(array $skillNames): string
    {
        $instructions = [];

        foreach ($skillNames as $name) {
            if (! $this->registry->has($name)) {
                continue;
            }

            $skill = $this->registry->get($name);
            $instructions[] = sprintf(
                "<skill name=\"%s\">\n%s\n</skill>",
                $skill->name,
                $skill->instructions,
            );
        }

        if ($instructions === []) {
            return '';
        }

        return "<active_skills>\n" . implode("\n\n", $instructions) . "\n</active_skills>";
    }

    /**
     * Inject skill instructions into the payload.
     */
    protected function injectSkillInstructions(mixed $payload, string $skillInstructions): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        // Add skill instructions as a variable that can be used in prompts
        $payload['skill_instructions'] = $skillInstructions;

        // If there are messages in the payload, insert skill instructions after existing system messages
        if (isset($payload['messages']) && $payload['messages'] instanceof MessageCollection) {
            $payload['messages'] = $this->insertAfterSystemMessages(
                $payload['messages'],
                new SystemMessage($skillInstructions),
            );
        }

        return $payload;
    }

    /**
     * Insert a message after all existing system messages.
     */
    protected function insertAfterSystemMessages(
        MessageCollection $messages,
        SystemMessage $skillMessage,
    ): MessageCollection {
        // Find the index after the last system message
        $lastSystemIndex = -1;

        foreach ($messages->values() as $index => $message) {
            if ($message instanceof SystemMessage) {
                $lastSystemIndex = $index;
            }
        }

        // Insert after the last system message, or at the beginning if none exist
        $insertPosition = $lastSystemIndex + 1;

        // Split the collection and insert the skill message
        $before = $messages->slice(0, $insertPosition);
        $after = $messages->slice($insertPosition);

        return $before->push($skillMessage)->merge($after);
    }
}
