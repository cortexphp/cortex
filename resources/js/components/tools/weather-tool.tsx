import { makeAssistantTool } from "@assistant-ui/react";
import { WeatherCard } from "./weather-card";

export const WeatherToolUI = makeAssistantTool({
    toolName: "get_weather",
    render: ({ args, result, status }) => {
        if (status.type === "running") {
            return (
                <div className="flex items-center gap-2">
                    <span>
                        Checking weather in {args.location as string}...
                    </span>
                </div>
            );
        }

        if (status.type === "incomplete" && status.reason === "error") {
            return (
                <div className="text-red-500">
                    Failed to get weather for {args.location as string}
                </div>
            );
        }

        let weatherResult: Record<string, unknown> | undefined = undefined;

        if (typeof result === "string") {
            weatherResult = JSON.parse(result) as Record<string, unknown>;
        }

        return (
            <WeatherCard
                temperature={
                    typeof weatherResult?.temperature === "number"
                        ? weatherResult?.temperature
                        : undefined
                }
                feelsLike={
                    typeof weatherResult?.feels_like === "number"
                        ? weatherResult?.feels_like
                        : undefined
                }
                humidity={
                    typeof weatherResult?.humidity === "number"
                        ? weatherResult?.humidity
                        : undefined
                }
                windSpeed={
                    typeof weatherResult?.wind_speed === "number"
                        ? weatherResult?.wind_speed
                        : undefined
                }
                windGusts={
                    typeof weatherResult?.wind_gusts === "number"
                        ? weatherResult?.wind_gusts
                        : undefined
                }
                conditions={
                    typeof weatherResult?.conditions === "string"
                        ? weatherResult?.conditions
                        : undefined
                }
                location={
                    typeof weatherResult?.location === "string"
                        ? weatherResult?.location
                        : undefined
                }
                temperatureUnit={
                    typeof weatherResult?.temperature_unit === "string"
                        ? weatherResult?.temperature_unit
                        : undefined
                }
                windSpeedUnit={
                    typeof weatherResult?.wind_speed_unit === "string"
                        ? weatherResult?.wind_speed_unit
                        : undefined
                }
                conditionsCode={
                    typeof weatherResult?.conditions_code === "number"
                        ? weatherResult?.conditions_code
                        : undefined
                }
                time={
                    typeof weatherResult?.time === "string"
                        ? weatherResult?.time
                        : undefined
                }
            />
        );
    },
});
