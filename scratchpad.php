<?php

declare(strict_types=1);

use Cortex\Cortex;
use Cortex\Prompts\Prompt;
use Cortex\JsonSchema\SchemaFactory;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\SystemMessage;

$prompt = Cortex::prompt([
    new SystemMessage('You are an expert at geography.'),
    new UserMessage('What is the capital of {country}?'),
]);

$result = $prompt->llm('openai')->invoke([
    'country' => 'France',
]);

// Or more simply
$result = Cortex::prompt('What is the capital of {country}?')
    ->metadata(
        provider: 'anthropic',
        model: 'claude-3-5-sonnet-20240620',
        structuredOutput: SchemaFactory::object()->properties(
            SchemaFactory::string('capital'),
        ),
    )
    ->llm()
    ->invoke([
        'country' => 'France',
    ]);

// Get a text prompt builder
$prompt = Cortex::prompt('What is the capital of {country}?');

// Get a chat prompt builder
$prompt = Cortex::prompt([
    new SystemMessage('You are an expert at geography.'),
    new UserMessage('What is the capital of {country}?'),
]);

// Get a prompt from the given factory
$prompt = Cortex::prompt()->factory('langfuse')->make('test-prompt');

// Get a chat prompt builder
$prompt = Cortex::prompt()->builder('chat')->messages([
    new SystemMessage('You are an expert at geography.'),
    new UserMessage('What is the capital of {country}?'),
]);

// Get a text prompt builder
$prompt = Cortex::prompt()->builder('text');

$prompt = Prompt::factory()->make('test-prompt');
$prompt = Prompt::builder()->messages([
    new SystemMessage('You are an expert at geography.'),
    new UserMessage('What is the capital of {country}?'),
]);

// Uses default llm driver
$result = Cortex::llm()->invoke([
    new SystemMessage('You are a helpful assistant'),
    new UserMessage('What is the capital of France?'),
]);

$schema = SchemaFactory::object()->properties(
    SchemaFactory::string('capital'),
);

$result = Cortex::llm()->withStructuredOutput($schema)->invoke([
    new UserMessage('What is the capital of France?'),
]);

// Specifies the driver and other options
$result = Cortex::llm('anthropic', 'claude-3-5-sonnet-20240620')
    ->withTemperature(0.5)
    ->withStreaming()
    ->invoke([
        new SystemMessage('You are a helpful assistant'),
        new UserMessage('What is the capital of France?'),
    ]);

// Run an agent with only input parameters
$agent = Cortex::agent('joke_generator')
    ->prompt('You are a joke generator. You generate jokes about {topic}.')
    ->llm('ollama:gpt-oss:20b')
    ->build();

$result = $agent->invoke(input: [
    'topic' => 'programming',
]);

// Run a task
$jokeGenerator = Cortex::task('joke_generator')
    ->llm('ollama', 'llama3.2')
    ->user('Tell me a joke about {topic}')
    ->output(SchemaFactory::object()->properties(
        SchemaFactory::string('joke'),
        SchemaFactory::string('punchline'),
    ));

$result = $jokeGenerator([
    'topic' => 'programming',
]);

$result = Cortex::embeddings('openai')
    ->invoke('Lorem ipsum dolor sit amet');
