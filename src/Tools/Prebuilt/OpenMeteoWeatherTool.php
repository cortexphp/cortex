<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Support\Facades\Http;
use Cortex\JsonSchema\Types\ObjectSchema;

class OpenMeteoWeatherTool extends AbstractTool
{
    public function name(): string
    {
        return 'weather_tool';
    }

    public function description(): string
    {
        return 'Get the current weather for a given location';
    }

    public function schema(): ObjectSchema
    {
        return Schema::object()->properties(
            Schema::string('location')->required(),
        );
    }

    public function invoke(ToolCall|array $toolCall = [], ?RuntimeConfig $config = null): mixed
    {
        $arguments = $this->getArguments($toolCall);

        if ($arguments !== []) {
            $this->schema()->validate($arguments);
        }

        $geocodeResponse = Http::get('https://geocoding-api.open-meteo.com/v1/search', [
            'name' => $arguments['location'],
            'count' => 1,
            'language' => $config?->context?->get('language') ?? 'en',
            'format' => 'json',
        ]);

        $latitude = $geocodeResponse->json('results.0.latitude');
        $longitude = $geocodeResponse->json('results.0.longitude');

        if (! $latitude || ! $longitude) {
            return 'Could not find location for: ' . $arguments['location'];
        }

        $weatherResponse = Http::get('https://api.open-meteo.com/v1/forecast', [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'current' => 'temperature_2m,precipitation,rain,showers,snowfall,cloud_cover,wind_speed_10m,apparent_temperature',
            'wind_speed_unit' => $config?->context?->get('wind_speed_unit') ?? 'mph',
        ]);

        return $weatherResponse->json();
    }
}
