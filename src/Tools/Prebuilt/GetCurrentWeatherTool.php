<?php

declare(strict_types=1);

namespace Cortex\Tools\Prebuilt;

use Cortex\JsonSchema\Schema;
use Cortex\LLM\Data\ToolCall;
use Cortex\Tools\AbstractTool;
use Cortex\Pipeline\RuntimeConfig;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Cortex\JsonSchema\Types\ObjectSchema;

class GetCurrentWeatherTool extends AbstractTool
{
    public function name(): string
    {
        return 'get_weather';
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

        $location = $arguments['location'];

        /** @var \Illuminate\Http\Client\Response $geocodeResponse */
        $geocodeResponse = Http::get('https://geocoding-api.open-meteo.com/v1/search', [
            'name' => $location,
            'count' => 1,
            'language' => $config?->context?->get('language') ?? 'en',
            'format' => 'json',
        ]);

        $name = $geocodeResponse->json('results.0.name');
        $latitude = $geocodeResponse->json('results.0.latitude');
        $longitude = $geocodeResponse->json('results.0.longitude');
        $timezone = $geocodeResponse->json('results.0.timezone');

        if (! $latitude || ! $longitude) {
            return 'Could not find location for: ' . $location;
        }

        $windSpeedUnit = $config?->context?->get('wind_speed_unit') ?? 'mph';
        $temperatureUnit = $config?->context?->get('temperature_unit') ?? 'celsius';

        /** @var \Illuminate\Http\Client\Response $weatherResponse */
        $weatherResponse = Http::get('https://api.open-meteo.com/v1/forecast', [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'current' => 'temperature_2m,apparent_temperature,relative_humidity_2m,wind_speed_10m,wind_gusts_10m,weather_code',
            'wind_speed_unit' => $windSpeedUnit,
            'temperature_unit' => $temperatureUnit,
        ]);

        $data = $weatherResponse->collect('current');
        $time = $data->get('time');
        $time = Date::parse($time, 'UTC')->setTimezone($timezone)->toDateTimeString();

        return [
            'time' => $time,
            'temperature' => $data->get('temperature_2m'),
            'feels_like' => $data->get('apparent_temperature'),
            'temperature_unit' => $temperatureUnit,
            'humidity' => $data->get('relative_humidity_2m'),
            'wind_speed' => $data->get('wind_speed_10m'),
            'wind_gusts' => $data->get('wind_gusts_10m'),
            'wind_speed_unit' => $windSpeedUnit,
            'conditions' => $this->getWeatherConditions($data->get('weather_code')),
            'conditions_code' => $data->get('weather_code'),
            'location' => $name,
        ];
    }

    protected function getWeatherConditions(int $code): string
    {
        $conditions = [
            0 => 'Clear sky',
            1 => 'Mainly clear',
            2 => 'Partly cloudy',
            3 => 'Overcast',
            45 => 'Foggy',
            48 => 'Depositing rime fog',
            51 => 'Light drizzle',
            53 => 'Moderate drizzle',
            55 => 'Dense drizzle',
            56 => 'Light freezing drizzle',
            57 => 'Dense freezing drizzle',
            61 => 'Slight rain',
            63 => 'Moderate rain',
            65 => 'Heavy rain',
            66 => 'Light freezing rain',
            67 => 'Heavy freezing rain',
            71 => 'Slight snow fall',
            73 => 'Moderate snow fall',
            75 => 'Heavy snow fall',
            77 => 'Snow grains',
            80 => 'Slight rain showers',
            81 => 'Moderate rain showers',
            82 => 'Violent rain showers',
            85 => 'Slight snow showers',
            86 => 'Heavy snow showers',
            95 => 'Thunderstorm',
            96 => 'Thunderstorm with slight hail',
            99 => 'Thunderstorm with heavy hail',
        ];

        return $conditions[$code] ?? 'Unknown';
    }
}
