<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Cortex\Agents\Data\Step;
use Illuminate\Support\Fluent;
use Illuminate\Support\Collection;

/**
 * @extends Fluent<string, mixed>
 */
class Context extends Fluent
{
    /**
     * @return \Illuminate\Support\Collection<int, \Cortex\Agents\Data\Step>
     */
    public function getSteps(): Collection
    {
        return $this->get('steps', new Collection());
    }

    /**
     * @param \Illuminate\Support\Collection<int, \Cortex\Agents\Data\Step> $steps
     */
    public function setSteps(Collection $steps): void
    {
        $this->set('steps', $steps);
    }

    public function getCurrentStep(): Step
    {
        return $this->get('current_step', new Step(number: 1));
    }

    public function setCurrentStep(Step $step): void
    {
        $this->set('current_step', $step);
    }

    public function addStep(Step $step): void
    {
        $steps = $this->getSteps()->push($step);
        $this->setCurrentStep($step);
        $this->setSteps($steps);
    }
}
