<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Cortex\LLM\Data\Usage;
use Cortex\Agents\Data\Step;
use Illuminate\Support\Fluent;
use Illuminate\Support\Collection;
use Cortex\LLM\Data\Messages\MessageCollection;

/**
 * @extends Fluent<string, mixed>
 */
class Context extends Fluent
{
    public const string STEPS_KEY = 'steps';

    public const string CURRENT_STEP_KEY = 'current_step';

    public const string USAGE_SO_FAR_KEY = 'usage_so_far';

    public const string MESSAGE_HISTORY_KEY = 'message_history';

    public const string SHOULD_PARSE_OUTPUT_KEY = 'should_parse_output';

    /**
     * Get the steps from the context.
     *
     * @return \Illuminate\Support\Collection<int, \Cortex\Agents\Data\Step>
     */
    public function getSteps(): Collection
    {
        return $this->get(self::STEPS_KEY, new Collection());
    }

    /**
     * Determines if the context has any steps.
     */
    public function hasSteps(): bool
    {
        return $this->getSteps()->isNotEmpty();
    }

    /**
     * Set the steps in the context.
     *
     * @param \Illuminate\Support\Collection<int, \Cortex\Agents\Data\Step> $steps
     */
    public function setSteps(Collection $steps): void
    {
        $this->set(self::STEPS_KEY, $steps);
    }

    /**
     * Get the current step from the context.
     */
    public function getCurrentStep(): Step
    {
        return $this->get(self::CURRENT_STEP_KEY, new Step(number: 1));
    }

    /**
     * Get the current step number from the context.
     */
    public function getCurrentStepNumber(): int
    {
        return $this->getCurrentStep()->number;
    }

    /**
     * Set the current step in the context.
     */
    public function setCurrentStep(Step $step): void
    {
        $this->set(self::CURRENT_STEP_KEY, $step);
    }

    /**
     * Add a step to the context.
     */
    public function addStep(Step $step): void
    {
        $steps = $this->getSteps()->push($step);
        $this->setCurrentStep($step);
        $this->setSteps($steps);
    }

    /**
     * Add the initial step to the context.
     */
    public function addInitialStep(): void
    {
        $this->addStep(new Step(number: 1));
    }

    /**
     * Add a new step whilst incrementing the current step number.
     */
    public function addNextStep(): void
    {
        $this->addStep(new Step(number: $this->getCurrentStepNumber() + 1));
    }

    /**
     * Get the usage so far from the context.
     */
    public function getUsageSoFar(): Usage
    {
        return $this->get(self::USAGE_SO_FAR_KEY, Usage::empty());
    }

    /**
     * Set the usage so far in the context.
     */
    public function setUsageSoFar(Usage $usage): void
    {
        $this->set(self::USAGE_SO_FAR_KEY, $usage);
    }

    /**
     * Append usage to the context.
     */
    public function appendUsage(Usage $usage): static
    {
        $usageSoFar = $this->getUsageSoFar()->add($usage);
        $this->setUsageSoFar($usageSoFar);

        return $this;
    }

    /**
     * Get the message history from the context.
     */
    public function getMessageHistory(): MessageCollection
    {
        return $this->get(self::MESSAGE_HISTORY_KEY, new MessageCollection());
    }

    /**
     * Set the message history in the context.
     */
    public function setMessageHistory(MessageCollection $messages): void
    {
        $this->set(self::MESSAGE_HISTORY_KEY, $messages);
    }

    /**
     * Determine if the output should be parsed.
     */
    public function shouldParseOutput(): bool
    {
        return $this->get(self::SHOULD_PARSE_OUTPUT_KEY) ?? true;
    }

    /**
     * Set whether the output should be parsed.
     */
    public function setShouldParseOutput(bool $shouldParseOutput): void
    {
        $this->set(self::SHOULD_PARSE_OUTPUT_KEY, $shouldParseOutput);
    }
}
