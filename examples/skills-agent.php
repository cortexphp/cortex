<?php

/**
 * Example: Skills Agent
 *
 * This example demonstrates how to use the SkillsAgent to work with skills.
 *
 * Usage:
 *   php examples/skills-agent.php
 *
 * Make sure you have an LLM configured (e.g., ANTHROPIC_API_KEY or OPENAI_API_KEY)
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Cortex\Cortex;
use Cortex\Agents\Prebuilt\SkillsAgent;

// Bootstrap Laravel (if using in a Laravel app, this is automatic)
$app = require_once __DIR__ . '/../workbench/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Path to skills directory (using test fixtures as an example)
$skillsDirectory = __DIR__ . '/../tests/fixtures/skills';

// Create the skills agent
$agent = (new SkillsAgent())
    ->withSkillsDirectory($skillsDirectory)
    ->withLLM(Cortex::llm('anthropic', 'claude-haiku-4-5'))
    // ->withLLM(Cortex::llm('openai', 'gpt-4o-mini'))
    ->build();

// Example 1: List available skills
echo "=== Example 1: Asking about available skills ===\n\n";

$result = $agent->invoke('What skills do you have available?');
echo $result->content() . "\n\n";

// Example 2: Use a specific skill
echo "=== Example 2: Using the code-review skill ===\n\n";

$result = $agent->invoke('I need help reviewing some code. Can you use your code review skill to help me understand what to look for?');
echo $result->content() . "\n\n";

// Example 3: Interactive conversation
echo "=== Example 3: Following skill instructions ===\n\n";

$result = $agent->invoke('Help me create a cursor rule for always using strict types in PHP files');
echo $result->content() . "\n";
