<?php

declare(strict_types=1);

namespace Cortex\Tests\Unit\Agents;

use Cortex\Agents\Agent;
use Illuminate\Support\Arr;
use Cortex\Events\ChatModelEnd;
use Cortex\Events\ChatModelStart;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Event;
use Cortex\LLM\Data\Messages\UserMessage;

use function Cortex\Support\llm;
use function Cortex\Support\tool;

test('it can create an agent', function (): void {
    $agent = new Agent(
        name: 'History Tutor',
        prompt: 'You provide assistance with historical queries. Explain important events and context clearly.',
        llm: llm('ollama', 'qwen2.5:14b'),
    );

    $result = $agent->invoke([
        new UserMessage('When did sharks first appear?'),
    ]);

    dd($result);

    // $result = $agent->stream([
    //     new UserMessage('When did sharks first appear?'),
    // ]);

    // foreach ($result as $chunk) {
    //     dump($chunk->contentSoFar);
    // }
})->todo();

test('it can create an agent with tools', function (): void {
    // Event::listen(ChatModelStart::class, function (ChatModelStart $event): void {
    //     dump('llm start: ', $event->parameters);
    // });

    // Event::listen(ChatModelEnd::class, function (ChatModelEnd $event): void {
    //     dump('llm end: ', $event->result);
    // });

    $agent = new Agent(
        name: 'Weather Forecaster',
        prompt: 'You are a weather forecaster. Use the tool to get the weather for a given location.',
        llm: llm('ollama', 'mistral-small3.1')->ignoreFeatures(),
        tools: [
            tool(
                'get_weather',
                'Get the current weather for a given location',
                fn(string $location): string =>
                    vsprintf('{"location": "%s", "conditions": "%s", "temperature": %s, "unit": "celsius"}', [
                        $location,
                        Arr::random(['sunny', 'cloudy', 'rainy', 'snowing']),
                        14,
                    ]),
            ),
        ],
    );

    // $result = $agent->invoke([
    //     new UserMessage('What is the weather in London?'),
    // ]);

    // dump($result->generation->message->content());
    // dump($agent->getMemory()->getMessages()->toArray());
    // dd($agent->getUsage()->toArray());

    // $result = $agent->invoke([
    //     new UserMessage('What about Manchester?'),
    // ]);

    // dump($result->generation->message->content());
    // dump($agent->getMemory()->getMessages()->toArray());

    $result = $agent->stream([
        new UserMessage('What is the weather in London?'),
    ]);

    foreach ($result as $chunk) {
        dump($chunk->type->value);
        dump($chunk->contentSoFar);
    }

    dump($agent->getMemory()->getMessages()->toArray());
})->todo();

test('it can create an agent with a prompt instance', function (): void {
    Event::listen(ChatModelStart::class, function (ChatModelStart $event): void {
        dump('llm start: ', $event->parameters);
    });

    Event::listen(ChatModelEnd::class, function (ChatModelEnd $event): void {
        dump('llm end: ', $event->result);
    });

    $londonWeatherTool = tool(
        'london-weather-tool',
        'Returns year-to-date historical weather data for London',
        function (): string {
            $url = vsprintf('https://archive-api.open-meteo.com/v1/archive?latitude=51.5072&longitude=-0.1276&start_date=%s&end_date=%s&daily=temperature_2m_max,temperature_2m_min,precipitation_sum,windspeed_10m_max,snowfall_sum&timezone=auto', [
                today()->startOfYear()->format('Y-m-d'),
                today()->format('Y-m-d'),
            ]);

            $response = Http::get($url)->collect();

            dd($response);

            return $response->mapWithKeys(fn(array $item): array => [
                'date' => $item['daily']['time'],
                'temp_max' => $item['daily']['temperature_2m_max'],
                'temp_min' => $item['daily']['temperature_2m_min'],
                'rainfall' => $item['daily']['precipitation_sum'],
                'windspeed' => $item['daily']['windspeed_10m_max'],
                'snowfall' => $item['daily']['snowfall_sum'],
            ])->toJson();
        },
    );

    $weatherAgent = new Agent(
        name: 'london-weather-agent',
        prompt: <<<INSTRUCTIONS
                You are a helpful assistant with access to historical weather data for London.
                    - The data is limited to the current calendar year, from January 1st up to today's date.
                    - Use the provided tool (londonWeatherTool) to retrieve relevant data.
                    - Answer the user's question using that data.
                    - Keep responses concise, factual, and informative.
                    - If the question cannot be answered with available data, say so clearly.
            INSTRUCTIONS,
        llm: llm('ollama', 'mistral-small3.1')->ignoreFeatures(),
        tools: [$londonWeatherTool],
    );

    $result = $weatherAgent->invoke([
        new UserMessage('How many times has it rained this year?'),
    ]);

    // dd($result);
    dump($result->generation->message->content());
    dump($weatherAgent->getMemory()->getMessages()->toArray());
    dd($weatherAgent->getUsage()->toArray());
})->todo();
