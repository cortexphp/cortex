<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Experimental;

use Cortex\Facades\LLM;
use Cortex\Attributes\Tool;
use Cortex\Experimental\Agent;
use Cortex\Experimental\Routine;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\MessageCollection;

test('it can run callable tools', function (): void {
    $llm = LLM::provider('ollama')->withModel('llama3.1');
    // $llm = LLM::provider();

    $salesAgent = new Agent(
        'Sales Agent',
        <<<INSTRUCTIONS
            You are a sales agent for ACME Inc. Always answer in a sentence or less. Follow the following routine with the user:
            1. Ask them about any problems in their life related to catching roadrunners.
            2. Casually mention one of ACME's crazy made-up products can help.
             - Don't mention price.
            3. Once the user is bought in, drop a ridiculous price.
            4. Only after everything, and if the user says yes, tell them a crazy caveat and execute their order.
            INSTRUCTIONS,
        tools: [],
    );

    $transferToSales = #[Tool(
        name: 'transfer_to_sales_agent',
        description: 'User for anything sales or buying related.',
    )] function () use ($salesAgent): Agent {
        return $salesAgent;
    };

    $triageAgent = new Agent(
        'Triage Agent',
        <<<INSTRUCTIONS
            You are a customer service bot for ACME Inc. Introduce yourself.
            Always be very brief.
            Gather information to direct the customer to the right department.
            But make your questions subtle and natural.
            INSTRUCTIONS,
        tools: [$transferToSales],
    );

    $customerService = new Routine(
        $triageAgent,
        new MessageCollection([
            new UserMessage('{input}'),
        ]),
        $llm,
    );

    $result = $customerService([
        'input' => 'I want to buy a new car.',
    ]);

    dd($result);
})->skip();
