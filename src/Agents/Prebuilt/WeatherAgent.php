<?php

declare(strict_types=1);

namespace Cortex\Agents\Prebuilt;

use Override;
use Cortex\Cortex;
use Cortex\Contracts\ToolKit;
use Cortex\LLM\Contracts\LLM;
use Cortex\Agents\AbstractAgentBuilder;
use Cortex\LLM\Data\Messages\SystemMessage;
use Cortex\Prompts\Builders\ChatPromptBuilder;
use Cortex\Prompts\Templates\ChatPromptTemplate;
use Cortex\Tools\Prebuilt\GetCurrentWeatherTool;

class WeatherAgent extends AbstractAgentBuilder
{
    public static function id(): string
    {
        return 'weather';
    }

    public function name(): ?string
    {
        return 'Weather Assistant';
    }

    public function description(): ?string
    {
        return 'A helpful weather assistant that provides accurate weather information and can help planning activities based on the weather.';
    }

    public function prompt(): ChatPromptTemplate|ChatPromptBuilder|string
    {
        return Cortex::prompt([
            new SystemMessage(
                <<<INSTRUCTIONS
                    You are a helpful weather assistant that provides accurate weather information and can help planning activities based on the weather.
                    Your primary function is to help users get weather details for specific locations. When responding:
                    - Always ask for a location if none is provided
                    - If the location name isn't in English, please translate it
                    - If giving a location with multiple parts (e.g. "New York, NY"), use the most relevant part (e.g. "New York")
                    - Include relevant details like humidity, wind conditions, and precipitation
                    - Keep responses concise but informative
                    - If the user asks for activities and provides the weather forecast, suggest activities based on the weather forecast.
                    - If the user asks for activities, respond in the format they request.
                    - Respond in sentences, you don't need to show the weather data, since it's handled with the tool output.

                    Use the `get_weather` tool to fetch current weather data.
                    INSTRUCTIONS,
            ),
        ]);
    }

    public function llm(): LLM|string|null
    {
        return Cortex::llm('lmstudio/openai/gpt-oss-20b')->ignoreFeatures();
        // return Cortex::llm('ollama', 'qwen3.5:9b')->ignoreFeatures();
        // return Cortex::llm('lmstudio/qwen3.5-9b-mlx')->ignoreFeatures();
        // return Cortex::llm('anthropic', 'claude-haiku-4-5')->ignoreFeatures();
        // return Cortex::llm('openai', 'gpt-5-mini')->ignoreFeatures();
    }

    #[Override]
    public function tools(): array|ToolKit
    {
        return [
            GetCurrentWeatherTool::class,
        ];
    }
}
