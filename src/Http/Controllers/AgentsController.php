<?php

declare(strict_types=1);

namespace Cortex\Http\Controllers;

use Cortex\Agents\Agent;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Cortex\LLM\Data\Messages\UserMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

use function Cortex\Support\llm;
use function Cortex\Support\tool;

class AgentsController extends Controller
{
    public function invoke(string $agent, Request $request): JsonResponse
    {
        $weatherForecaster = new Agent(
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
                            random_int(10, 20),
                        ]),
                ),
            ],
        );

        $result = $weatherForecaster->invoke([
            new UserMessage($request->input('message')),
        ]);

        return response()->json($result);
    }

    public function stream(string $agent, Request $request): StreamedResponse
    {
        $agent = new Agent(
            name: 'History Tutor',
            prompt: 'You provide assistance with historical queries. Explain important events and context clearly.',
            // llm: llm('ollama', 'qwen2.5:14b'),
            llm: llm('openai'),
        );

        $result = $agent->stream([
            new UserMessage($request->input('message')),
        ]);

        return $result->streamResponse();
    }
}
