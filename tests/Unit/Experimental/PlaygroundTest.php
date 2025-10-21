<?php

declare(strict_types=1);

use Cortex\Cortex;
use Cortex\Pipeline;
use Cortex\Facades\LLM;
use Cortex\Facades\ModelInfo;
use Cortex\Tasks\Enums\TaskType;
use Cortex\Events\ChatModelStart;
use Cortex\JsonSchema\SchemaFactory;
use Illuminate\Support\Facades\Event;
use Cortex\JsonSchema\Types\StringSchema;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\ModelInfo\Enums\ModelProvider;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\LLM\Contracts\LLM as LLMContract;
use Cortex\OutputParsers\XmlTagOutputParser;
use Cortex\Tasks\Enums\StructuredOutputMode;
use Cortex\LLM\Data\Messages\DeveloperMessage;
use Cortex\LLM\Data\Messages\Content\FileContent;
use Cortex\LLM\Data\Messages\Content\TextContent;
use Cortex\LLM\Data\Messages\Content\AudioContent;

use function Cortex\Support\llm;
use function Cortex\Support\task;
use function Cortex\Support\prompt;

test('vision', function (): void {
    // $llm = LLM::provider();
    // $llm = LLM::provider('ollama')->withModel('gemma3:12b');

    // dd($llm->getModelInfo());

    $imageUrl = 'https://fastly.picsum.photos/id/998/536/354.jpg?hmac=cNFC6nFRlL4sRw1cTQAwmISZD2dkM-nvceFSIqTVKOA';
    // $base64Image = base64_encode(file_get_contents($imageUrl));

    // $dataUrl = DataUrl::create(file_get_contents($imageUrl), 'image/jpeg', base64Encode: true);

    $prompt = prompt([
        new UserMessage([
            new TextContent('What is in this image?'),
            new FileContent('data:{mime_type};base64,{base64_data}'),
            // new FileContent('{base64_image}', 'image/jpeg'),
            // new FileContent('https://fastly.picsum.photos/id/237/200/300.jpg?hmac=TmmQSbShHz9CdQm0NkEjx1Dyh_Y984R9LpNrpvH2D_U', 'image/jpeg'),
        ]),
    ]);

    $describeImage = $prompt->llm(
        'ollama',
        fn(LLMContract $llm): \Cortex\LLM\Contracts\LLM => $llm
            ->withModel('gemma3:12b')
            ->withStructuredOutput(
                SchemaFactory::object()->properties(SchemaFactory::string('description')->required()),
            ),
    );

    /** @var \Cortex\LLM\Data\ChatStreamResult $result */
    $result = $describeImage->stream([
        'mime_type' => 'image/jpeg',
        'base64_data' => base64_encode(file_get_contents($imageUrl)),
    ]);

    foreach ($result as $chunk) {
        dump($chunk->parsedOutput);
    }

    dd('done');
})->skip();

test('audio', function (): void {
    $audioUrl = 'https://cdn.openai.com/API/docs/audio/alloy.wav';
    $audioData = file_get_contents($audioUrl);
    $base64Data = base64_encode($audioData);

    $prompt = prompt([
        new UserMessage([
            new TextContent('What is in this recording?'),
            new AudioContent($base64Data, 'wav'),
        ]),
    ]);

    $analyseAudio = $prompt->llm(
        'openai',
        fn(LLMContract $llm): \Cortex\LLM\Contracts\LLM => $llm->withModel('gpt-4o-audio-preview')->ignoreFeatures(),
    );

    foreach ($analyseAudio->stream() as $chunk) {
        dump($chunk->contentSoFar);
    }

    dd('done');
})->skip();

test('piping tasks with structured output', function (): void {
    // Event::listen(ChatModelStart::class, function (ChatModelStart $event): void {
    //     dump($event->parameters);
    // });

    // Event::listen(ChatModelEnd::class, function (ChatModelEnd $event): void {
    //     dump($event->result);
    // });

    // $generateStoryIdea = task('generate_story_idea', TaskType::Structured)
    //     // ->llm('ollama', 'qwen2.5:14b')
    //     ->llm('github')
    //     ->system('You are an expert story ideator.')
    //     ->user('Generate a story idea about {topic}. Only answer in a single sentence.')
    //     ->properties(new StringSchema('story_idea'));

    $prompt = Cortex::prompt([
        new SystemMessage('You are an expert story ideator.'),
        new UserMessage('Generate a story idea about {topic}. Only answer in a single sentence.'),
    ]);

    $generateStoryIdea = $prompt->llm('openai', function (LLMContract $llm): LLMContract {
        return $llm->withModel('gpt-4o-mini')
            ->withStructuredOutput(
                output: SchemaFactory::object()->properties(SchemaFactory::string('story_idea')->required()),
                outputMode: StructuredOutputMode::Auto,
            );
    });

    // $generateStoryIdea = $prompt->llm('github', function (LLMContract $llm): LLMContract {
    //         return $llm->withFeatures(ModelFeature::ToolCalling, ModelFeature::StructuredOutput, ModelFeature::JsonOutput)
    //             // ->withModel('xai/grok-3-mini')
    //             // ->withModel('mistral-small3.1')
    //             ->withStructuredOutput(
    //                 output: SchemaFactory::object()->properties(SchemaFactory::string('story_idea')->required()),
    //                 outputMode: StructuredOutputMode::Auto,
    //             );
    //     });

    // dd($generateStoryIdea->invoke([
    //     'topic' => 'a dragon',
    // ]));

    foreach ($generateStoryIdea->stream([
        'topic' => 'a dragon',
    ]) as $chunk) {
        dump(sprintf('TYPE: %s', $chunk->type->value));
        dump(sprintf('CONTENT: %s', $chunk->message->content));
        dump(sprintf('FINISH REASON: %s', $chunk->finishReason?->value));
        dump(sprintf('USAGE: %s', json_encode($chunk->usage?->toArray())));
        dump(sprintf('IS FINAL: %s', (bool) $chunk->isFinal));
        dump('--------------------------------');
    }

    dd('done');

    $writeStoryAboutIdea = task('write_story', TaskType::Structured)
        ->llm('ollama', 'qwen2.5:14b')
        ->messages([
            new SystemMessage('You are an adept story writer.'),
            new UserMessage("Write a story about the following idea. The story should only be 3 paragraphs.\n\nIdea: {story_idea}"),
        ])
        ->properties(new StringSchema('story'));

    dd($generateStoryIdea->pipe($writeStoryAboutIdea)->invoke([
        'topic' => 'a dragon',
    ]));

    // foreach ($generateStoryIdea->pipe($writeStoryAboutIdea)->stream(['topic' => 'laravel']) as $chunk) {
    //     dump($chunk);
    // }

    // dd('done');

    $rewriteStory = task('rewrite_story', TaskType::Structured)
        ->llm('lmstudio')
        ->system('You are an expert novelist that writes in the style of Hemmingway.')
        ->user("Make a final revision of this story in your voice:\n\n{story}")
        ->properties(new StringSchema('revised_story'));

    $result = $generateStoryIdea
        ->pipe($writeStoryAboutIdea)
        ->pipe($rewriteStory)
        ->invoke([
            'topic' => 'a troll',
        ]);

    dd($result);

    // TODO: add a new class of TaskPipeline, that allows the above to be composed like:
    // $createStory = new CreateAStory();
    // $result = $createStory->invoke(['topic' => 'a troll']);

    expect($result)->toBeArray()->toHaveKey('revised_story');

})->skip();

test('task builder types', function (): void {
    $simpleTellAJoke = task('tell_a_joke', TaskType::Text)
        ->system('You are a comedian.')
        ->user('Tell a joke about {topic}.')
        ->llm('ollama', 'nemotron-mini');

    $tellAJokeStructured = task('tell_a_joke', TaskType::Structured)
        ->system('You are a comedian.')
        ->user('Tell a joke about {topic}.')
        ->llm('ollama', 'nemotron-mini')
        ->properties(
            new StringSchema('setup'),
            new StringSchema('punchline'),
        );

    dump($simpleTellAJoke->invoke([
        'topic' => 'elvis presley',
    ]));
    dd($tellAJokeStructured->invoke([
        'topic' => 'michael jackson',
    ]));
})->skip();

test('task to extract structured output from image', function (): void {
    $extractFromImage = task('extract_from_image', TaskType::Structured)
        ->messages([
            new UserMessage([
                new TextContent('Extract the data from the invoice.'),
                new FileContent('{image_url}'),
            ]),
        ])
        ->llm('openai', 'gpt-4o-mini')
        ->properties(
            new StringSchema('invoice_number'),
            new StringSchema('invoice_date'),
            new StringSchema('due_date'),
            new StringSchema('total_amount'),
            new StringSchema('currency'),
            new StringSchema('payment_terms'),
            new StringSchema('customer_name'),
        );

    $result = $extractFromImage->invoke([
        'image_url' => 'https://i.imgur.com/g7GeLCe.png',
    ]);

    dd($result);
})->skip();

test('parallel group 1', function (): void {
    $dogJoke = task('tell_a_dog_joke', TaskType::Structured)
        ->system('You are a comedian.')
        ->user('Tell a joke about dogs.')
        ->llm('groq')
        ->properties(
            new StringSchema('setup_dog'),
            new StringSchema('punchline_dog'),
        );

    $catJoke = task('tell_a_cat_joke', TaskType::Structured)
        ->system('You are a comedian.')
        ->user('Tell a joke about cats.')
        ->llm('groq')
        ->properties(
            new StringSchema('setup_cat'),
            new StringSchema('punchline_cat'),
        );

    $mouseJoke = task('tell_a_mouse_joke', TaskType::Structured)
        ->system('You are a comedian.')
        ->user('Tell a joke about mice.')
        ->llm('groq')
        ->properties(
            new StringSchema('setup_mouse'),
            new StringSchema('punchline_mouse'),
        );

    $pipeline = new Pipeline();

    $pipeline->pipe([$dogJoke, $catJoke, $mouseJoke]);
    // $pipeline->pipe($dogJoke)->pipe($catJoke)->pipe($mouseJoke);

    // dd($pipeline);

    // $result = $pipeline->invoke();
    // dump($result);

    // Benchmark::dd(function () use ($pipeline) {
    //     $result = $pipeline->invoke();
    //     dump($result);
    // });

    $result = $pipeline->stream();
    dd($result);
})->skip();

test('reasoning output', function (): void {
    $pipeline = prompt('What is the weight of the moon?')
        ->llm('ollama', 'deepseek-r1:32b')
        ->pipe(new XmlTagOutputParser('think'));

    $result = $pipeline->stream();

    foreach ($result as $chunk) {
        dump($chunk);
    }
})->skip();

test('guardrails', function (): void {
    enum Sentiment: string
    {
        case Positive = 'positive';
        case Negative = 'negative';
        case Neutral = 'neutral';
    }

    $analyseSentiment = task('sentiment_analysis', TaskType::Structured)
        ->llm('ollama', 'mistral-small')
        ->user('Analyze the sentiment of this text: {input}')
        ->output(Sentiment::class)
        // ->pipe(function (Sentiment $sentiment, Closure $next) {
        //     if ($sentiment === Sentiment::Negative) {
        //         throw new \Exception('Negative sentiment detected');
        //     }

        //     $response = $next($sentiment);

        //     return $response . ' (after pipe)';
        // })
        ->pipe(function (Sentiment $sentiment, Closure $next) {
            return $next('The sentiment is: ' . $sentiment->value);
        });

    $result = $analyseSentiment->invoke([
        'input' => 'I am happy',
    ]);

    dd($result);
})->skip();

test('reasoning task', function (): void {
    $task = task('reasoning')
        ->messages([
            new DeveloperMessage(
                <<<'PROMPT'
                    {goal}

                    {return_format}

                    {warnings}

                    {context}
                    PROMPT,
            ),
        ])
        ->llm('openai', 'o1-mini')
        ->build();

    $result = $task->invoke([
        'goal' => 'What is the weight of the moon?',
        'return_format' => 'xml',
        'warnings' => 'Do not hallucinate.',
        'context' => 'The moon is a natural satellite of the Earth.',
    ]);

    dd($result);
})->skip();

test('anthropic real', function (): void {
    Event::listen(ChatModelStart::class, function (ChatModelStart $event): void {
        dump($event->parameters);
    });

    $prompt = Cortex::prompt()
        ->builder()
        ->messages([
            new SystemMessage('You are an expert story ideator.'),
            new UserMessage('Generate a story idea about {topic}. Only answer in a single sentence.'),
            // new UserMessage('What is the weight of the moon? Think step by step.'),
        ])
        ->metadata(
            provider: 'anthropic',
            model: 'claude-sonnet-4-20250514',
            structuredOutput: SchemaFactory::object()->properties(
                SchemaFactory::string('story_idea')->required(),
            ),
            structuredOutputMode: StructuredOutputMode::Json,
            // parameters: [
            //     'max_tokens' => 3000,
            //     'thinking' => [
            //         'type' => 'enabled',
            //         'budget_tokens' => 2000,
            //     ],
            // ],
        );

    // dd($prompt->llm()->invoke([
    //     'topic' => 'dragons',
    // ]));

    $result = $prompt->llm()->stream([
        'topic' => 'trolls',
    ]);

    foreach ($result as $chunk) {
        dump($chunk->parsedOutput);
    }

    dd('done');

    $tellAJoke = $prompt->llm(
        'anthropic',
        fn(LLMContract $llm): \Cortex\LLM\Contracts\LLM => $llm->withStructuredOutput(
            output: SchemaFactory::object()
                ->properties(
                    SchemaFactory::string('setup')->required(),
                    SchemaFactory::string('punchline')->required(),
                ),
            outputMode: StructuredOutputMode::Json,
        ),
    );

    dd($tellAJoke->invoke([
        'topic' => 'dragons',
    ])->parsedOutput);
})->skip();

test('model info', function (): void {
    $result = ModelInfo::getModels(ModelProvider::XAI);
    // $result = ModelInfo::getModels(ModelProvider::Ollama);
    // $result = ModelInfo::getModels(ModelProvider::Gemini);
    // $result = ModelInfo::getModelInfo(ModelProvider::Gemini, 'gemini-2.5-pro-preview-tts');
    // $result = ModelInfo::getModelInfo(ModelProvider::Ollama, 'llama3.2-vision:latest');
    // $result = ModelInfo::getModelInfo(ModelProvider::OpenAI, 'gpt-4.1');
    // $result = ModelInfo::getModelInfo(ModelProvider::XAI, 'grok-3');

    // $result = ModelProvider::OpenAI->info('gpt-4o');

    dd($result);
})->skip();

test('openai responses', function (): void {
    Event::listen(ChatModelStart::class, function (ChatModelStart $event): void {
        dump($event->parameters);
    });

    $result = LLM::provider('openai')
        ->withModel('gpt-5-mini')
        ->withParameters([
            'reasoning' => [
                'effort' => 'low',
            ],
        ])
        ->invoke('How much wood would a woodchuck chuck?');

    dd($result);
})->skip();
