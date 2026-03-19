<?php

namespace Workbench\App\Providers;

use Cortex\Cortex;
use Cortex\Agents\Agent;
use Cortex\JsonSchema\Schema;
use function Cortex\Support\tool;
use Cortex\Memory\Stores\CacheStore;
use Cortex\Agents\Prebuilt\SkillsAgent;

use Illuminate\Support\ServiceProvider;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\SystemMessage;
use function Orchestra\Testbench\package_path;

class CortexServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        config()->set(
            'cortex.prompt_factory.blade.path',
            package_path('workbench/resources/views/prompts'),
        );

        Cortex::registerAgent(new Agent(
            id: 'holiday_generator',
            prompt: 'Invent a new holiday and describe its traditions. Max 3 sentences.',
            llm: Cortex::llm('lmstudio/openai/gpt-oss-20b')->withTemperature(1.5),
            output: [
                Schema::string('name')->required(),
                Schema::string('description')->required(),
            ],
        ));

        Cortex::registerAgent(new Agent(
            id: 'quote_of_the_day',
            prompt: 'Generate a quote of the day about {topic}.',
            llm: 'lmstudio/openai/gpt-oss-20b',
            output: [
                Schema::string('quote')
                    ->description('Do not include the author in the quote. Just a single sentence.')
                    ->required(),
                Schema::string('author')
                    ->required(),
            ],
        ));

        Cortex::registerAgent(new Agent(
            id: 'comedian',
            prompt: Cortex::prompt()
                ->builder()
                ->messages([
                    new SystemMessage('You are a comedian.'),
                    new UserMessage('Tell me a joke about {topic}.'),
                ])
                ->metadata(
                    // provider: 'anthropic',
                    // model: 'claude-haiku-4-5',
                    provider: 'lmstudio',
                    model: 'openai/gpt-oss-20b',
                    // provider: 'ollama',
                    // model: 'gpt-oss:20b',
                    parameters: [
                        'max_tokens' => 100,
                        'max_output_tokens' => 100,
                    ],
                    structuredOutputMode: StructuredOutputMode::Json,
                    structuredOutput: Schema::object()->properties(
                        Schema::string('setup')->required(),
                        Schema::string('punchline')->required(),
                    ),
                ),
        ));

        $translationAgent = new Agent(
            id: 'translation_agent',
            prompt: Cortex::prompt([
                new UserMessage(
                    <<<PROMPT
                    You are a professional {source_language} ({source_code}) to {target_language} ({target_code}) translator. Your goal is to accurately convey the meaning and nuances of the original {source_language} text while adhering to {target_language} grammar, vocabulary, and cultural sensitivities.
                    Produce only the {target_language} translation, without any additional explanations or commentary. Please translate the following {source_language} text into {target_language}:

                    {input}
                    PROMPT,
                ),
            ]),
            llm: 'lmstudio/translategemma-4b-it',
        );

        $storyTopicGenerator = new Agent(
            id: 'story_idea_generator',
            prompt: 'Create a random story topic. Respond with a single word or phrase.',
            llm: 'lmstudio/openai/gpt-oss-20b',
            output: [
                Schema::string('topic')->required(),
            ],
        );

        $storyIdeaGenerator = new Agent(
            id: 'story_idea_generator',
            prompt: 'Generate a story idea about {topic}. Maximum 100 words.',
            llm: 'lmstudio/openai/gpt-oss-20b',
        );

        $storyWriter = new Agent(
            id: 'story_writer',
            prompt: 'You are a story writer. You only write short stories. Call the `get_random_story_topic` tool to get a story topic and the `flesh_out_story_idea` tool to flesh out a story idea.',
            llm: 'anthropic/claude-3-7-sonnet-20250219',
            tools: [
                $storyTopicGenerator->asTool('get_random_story_topic', 'Generate a random story topic.'),
                $storyIdeaGenerator->asTool('flesh_out_story_idea', 'Flesh out a story idea about a given topic.'),
            ],
        );

        Cortex::registerAgent($storyWriter);

        Cortex::registerAgent(new Agent(
            id: 'generic',
            name: 'Generic Assistant',
            description: 'A helpful assistant that can answer questions.',
            prompt: 'You are a helpful assistant.',
            // llm: 'lmstudio/qwen3.5-9b-mlx',
            // llm: 'ollama/qwen3.5:9b',
            llm: 'lmstudio/openai/gpt-oss-20b',
            tools: [
                // $translationAgent->asTool('translate', 'Translate text from one language to another.'),
                // $storyIdeaGenerator->asTool('generate_story_idea', 'Generate a story idea about a given topic.'),
            ],
        ));

        Cortex::registerAgent(new Agent(
            id: 'image_processor',
            name: 'Image Processor',
            description: 'A helpful assistant that can process images.',
            llm: 'lmstudio/qwen/qwen3-vl-8b',
        ));

        Cortex::registerAgent(new Agent(
            id: 'ollama_anthropic',
            name: 'Ollama Anthropic Assistant',
            description: 'A helpful assistant that can answer questions.',
            prompt: 'You are a helpful assistant.',
            llm: Cortex::llm('ollama/gpt-oss:20b')
                ->withMaxTokens(2048)
                ->withParameters([
                    'thinking' => [
                        'type' => 'enabled',
                        'budget_tokens' => 1024,
                    ],
                ]),
        ));

        Cortex::registerAgent(new Agent(
            id: 'generic_thinking',
            name: 'Thinking Assistant',
            description: 'A helpful assistant that can think and reason about the user\'s question.',
            prompt: 'You are a helpful assistant.',
            // llm: Cortex::llm('anthropic/claude-3-7-sonnet-20250219')
            // llm: Cortex::llm('lmstudio/qwen3.5-9b-mlx')
            llm: Cortex::llm('ollama/qwen3.5:9b')
                ->withMaxTokens(2048)
                ->withParameters([
                    'thinking' => [
                        'type' => 'enabled',
                        'budget_tokens' => 1024,
                    ],
                ])
        ));

        Cortex::registerAgent(new Agent(
            id: 'generic_anthropic',
            prompt: 'You are a helpful assistant.',
            llm: 'anthropic/claude-3-7-sonnet-20250219'
        ));

        Cortex::registerAgent(new Agent(
            id: 'code_generator',
            prompt: Cortex::prompt()->factory('blade')->make('example'),
        ));

        Cortex::registerAgent(new Agent(
            id: 'medical_assistant',
            name: 'Medical Assistant',
            description: 'Answer medical questions.',
            llm: 'lmstudio/medgemma-27b-text-it-mlx',
        ));

        $skillsAgent = new SkillsAgent()
            ->withSkillsDirectory(package_path('tests/fixtures/skills'))
            // ->withLLM(Cortex::llm('anthropic/claude-haiku-4-5')->ignoreFeatures())
            ->withLLM(Cortex::llm('ollama/qwen3.5:9b')->ignoreFeatures())
            ->build();

        Cortex::registerAgent($skillsAgent);
    }
}
