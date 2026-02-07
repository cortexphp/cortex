import {
    Cloud,
    Droplets,
    Wind,
    Thermometer,
    MapPin,
    Gauge,
    Clock,
} from "lucide-react";

interface WeatherCardProps {
    temperature?: number;
    feelsLike?: number;
    humidity?: number;
    windSpeed?: number;
    windGusts?: number;
    conditions?: string;
    location?: string;
    temperatureUnit?: string;
    windSpeedUnit?: string;
    conditionsCode?: number;
    time?: string;
}

const formatTime = (timeString?: string): string => {
    if (!timeString) return "";

    try {
        const date = new Date(timeString);
        const options: Intl.DateTimeFormatOptions = {
            hour: "numeric",
            minute: "2-digit",
        };
        return date.toLocaleTimeString("en-US", options);
    } catch {
        return timeString;
    }
};

const getWeatherGradient = (code?: number): string => {
    if (code === undefined) return "from-blue-500 to-blue-700";

    // Clear/Sunny
    if (code === 0 || code === 1) {
        return "from-sky-400 to-blue-500";
    }

    // Partly cloudy
    if (code === 2) {
        return "from-slate-400 to-blue-500";
    }

    // Overcast
    if (code === 3) {
        return "from-gray-500 to-gray-600";
    }

    // Fog
    if (code === 45 || code === 48) {
        return "from-gray-400 to-gray-500";
    }

    // Drizzle
    if (code >= 51 && code <= 57) {
        return "from-slate-500 to-blue-600";
    }

    // Rain
    if ((code >= 61 && code <= 67) || (code >= 80 && code <= 82)) {
        return "from-blue-600 to-slate-700";
    }

    // Snow
    if ((code >= 71 && code <= 77) || code === 85 || code === 86) {
        return "from-slate-300 to-blue-400";
    }

    // Thunderstorm
    if (code >= 95 && code <= 99) {
        return "from-slate-700 to-purple-900";
    }

    // Default
    return "from-blue-500 to-blue-700";
};

export const WeatherCard = ({
    temperature,
    feelsLike,
    humidity,
    windSpeed,
    windGusts,
    conditions,
    location,
    temperatureUnit = "celsius",
    windSpeedUnit = "mph",
    conditionsCode,
    time,
}: WeatherCardProps) => {
    const gradientColors = getWeatherGradient(conditionsCode);
    const formattedTime = formatTime(time);

    return (
        <div
            className={`w-full max-w-md rounded-xl bg-linear-to-br ${gradientColors} p-6 text-white shadow-lg mb-6`}
        >
            {/* Header with Location and Time */}
            <div className="mb-4 flex items-start justify-between">
                {location && (
                    <div className="flex items-center gap-2">
                        <MapPin className="h-5 w-5" />
                        <h3 className="text-xl font-semibold">{location}</h3>
                    </div>
                )}
                {formattedTime && (
                    <div className="flex items-center gap-1.5 text-sm opacity-80">
                        <Clock className="h-4 w-4" />
                        <span>{formattedTime}</span>
                    </div>
                )}
            </div>

            {/* Main Temperature Display */}
            <div className="mb-6 flex items-start justify-between">
                <div>
                    {temperature !== undefined && (
                        <div className="text-6xl font-bold">
                            {Math.round(temperature)}°
                        </div>
                    )}
                    {conditions && (
                        <div className="mt-2 flex items-center gap-2 text-lg">
                            <Cloud className="h-5 w-5" />
                            <span className="capitalize">{conditions}</span>
                        </div>
                    )}
                </div>
                {feelsLike !== undefined && (
                    <div className="text-right">
                        <div className="text-sm opacity-80">Feels like</div>
                        <div className="text-3xl font-semibold">
                            {Math.round(feelsLike)}°
                        </div>
                    </div>
                )}
            </div>

            {/* Weather Details Grid */}
            <div className="grid grid-cols-2 gap-4 rounded-lg bg-white/10 p-4 backdrop-blur-sm">
                {humidity !== undefined && (
                    <div className="flex items-center gap-3">
                        <div className="rounded-full bg-white/20 p-2">
                            <Droplets className="h-5 w-5" />
                        </div>
                        <div>
                            <div className="text-sm opacity-80">Humidity</div>
                            <div className="text-lg font-semibold">
                                {Math.round(humidity)}%
                            </div>
                        </div>
                    </div>
                )}

                {windSpeed !== undefined && (
                    <div className="flex items-center gap-3">
                        <div className="rounded-full bg-white/20 p-2">
                            <Wind className="h-5 w-5" />
                        </div>
                        <div>
                            <div className="text-sm opacity-80">Wind Speed</div>
                            <div className="text-lg font-semibold">
                                {Math.round(windSpeed)} {windSpeedUnit}
                            </div>
                        </div>
                    </div>
                )}

                {windGusts !== undefined && (
                    <div className="flex items-center gap-3">
                        <div className="rounded-full bg-white/20 p-2">
                            <Gauge className="h-5 w-5" />
                        </div>
                        <div>
                            <div className="text-sm opacity-80">Wind Gusts</div>
                            <div className="text-lg font-semibold">
                                {Math.round(windGusts)} {windSpeedUnit}
                            </div>
                        </div>
                    </div>
                )}

                {feelsLike !== undefined && temperature !== undefined && (
                    <div className="flex items-center gap-3">
                        <div className="rounded-full bg-white/20 p-2">
                            <Thermometer className="h-5 w-5" />
                        </div>
                        <div>
                            <div className="text-sm opacity-80">
                                Temperature
                            </div>
                            <div className="text-lg font-semibold">
                                {Math.round(temperature)}°
                                {temperatureUnit === "celsius" ? "C" : "F"}
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
};
