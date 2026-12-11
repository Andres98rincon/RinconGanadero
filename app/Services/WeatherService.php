<?php

namespace App\Services;

use App\Models\Farm;
use App\Models\WeatherReading;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Consulta el pronóstico de Open-Meteo (servicio gratuito, sin clave) para la
 * ubicación de cada finca y guarda las lecturas de temperatura y humedad.
 *
 * @phpstan-type WeatherDay array{date: CarbonImmutable, is_past: bool, is_today: bool, weather_code: ?int, temperature_max: ?float, temperature_min: ?float, precipitation_sum: float, precipitation_probability: ?int, wind_speed_max: ?float}
 * @phpstan-type WeatherForecast array{current: array{observed_at: CarbonImmutable, temperature: float, apparent_temperature: ?float, humidity: ?int, precipitation: ?float, wind_speed: ?float, weather_code: ?int}, today: CarbonImmutable, days: list<WeatherDay>, past_precipitation_mm: float, fetched_at: CarbonImmutable}
 */
class WeatherService
{
    public const PAST_DAYS = 7;

    public const FORECAST_DAYS = 7;

    /** Minutos que se espera antes de volver a consultar una ubicación cuyo pronóstico falló. */
    public const FAILURE_RETRY_MINUTES = 5;

    /**
     * Códigos meteorológicos de la Organización Meteorológica Mundial usados por Open-Meteo.
     *
     * @var array<int, array{label: string, icon: string}>
     */
    public const CONDITIONS = [
        0 => ['label' => 'Despejado', 'icon' => '☀️'],
        1 => ['label' => 'Mayormente despejado', 'icon' => '🌤️'],
        2 => ['label' => 'Parcialmente nublado', 'icon' => '⛅'],
        3 => ['label' => 'Nublado', 'icon' => '☁️'],
        45 => ['label' => 'Niebla', 'icon' => '🌫️'],
        48 => ['label' => 'Niebla con escarcha', 'icon' => '🌫️'],
        51 => ['label' => 'Llovizna ligera', 'icon' => '🌦️'],
        53 => ['label' => 'Llovizna', 'icon' => '🌦️'],
        55 => ['label' => 'Llovizna intensa', 'icon' => '🌧️'],
        56 => ['label' => 'Llovizna helada', 'icon' => '🌧️'],
        57 => ['label' => 'Llovizna helada intensa', 'icon' => '🌧️'],
        61 => ['label' => 'Lluvia ligera', 'icon' => '🌦️'],
        63 => ['label' => 'Lluvia', 'icon' => '🌧️'],
        65 => ['label' => 'Lluvia fuerte', 'icon' => '🌧️'],
        66 => ['label' => 'Lluvia helada', 'icon' => '🌧️'],
        67 => ['label' => 'Lluvia helada fuerte', 'icon' => '🌧️'],
        71 => ['label' => 'Nevada ligera', 'icon' => '🌨️'],
        73 => ['label' => 'Nevada', 'icon' => '🌨️'],
        75 => ['label' => 'Nevada fuerte', 'icon' => '❄️'],
        77 => ['label' => 'Granizo fino', 'icon' => '🌨️'],
        80 => ['label' => 'Chubascos ligeros', 'icon' => '🌦️'],
        81 => ['label' => 'Chubascos', 'icon' => '🌧️'],
        82 => ['label' => 'Chubascos violentos', 'icon' => '⛈️'],
        85 => ['label' => 'Chubascos de nieve', 'icon' => '🌨️'],
        86 => ['label' => 'Chubascos de nieve fuertes', 'icon' => '❄️'],
        95 => ['label' => 'Tormenta eléctrica', 'icon' => '⛈️'],
        96 => ['label' => 'Tormenta con granizo', 'icon' => '⛈️'],
        99 => ['label' => 'Tormenta con granizo fuerte', 'icon' => '⛈️'],
    ];

    /**
     * @return array{label: string, icon: string}
     */
    public static function condition(?int $weatherCode): array
    {
        return self::CONDITIONS[$weatherCode] ?? ['label' => 'Sin dato', 'icon' => '🌡️'];
    }

    /**
     * Pronóstico de la finca o null si no tiene coordenadas o el servicio no responde.
     *
     * @return WeatherForecast|null
     */
    public function forecastFor(Farm $farm): ?array
    {
        if (! $farm->hasCoordinates()) {
            return null;
        }

        $latitude = round((float) $farm->latitude, 3);
        $longitude = round((float) $farm->longitude, 3);
        $cacheKey = "weather:forecast:{$latitude}:{$longitude}";

        $payload = Cache::get($cacheKey);

        if (! is_array($payload)) {
            // Si el servicio acaba de fallar para esta ubicación no se vuelve a esperar en cada visita.
            if (Cache::has("{$cacheKey}:failed")) {
                return null;
            }

            $payload = $this->requestForecast($latitude, $longitude);

            if ($payload === null) {
                Cache::put("{$cacheKey}:failed", true, now()->addMinutes(self::FAILURE_RETRY_MINUTES));

                return null;
            }

            Cache::put($cacheKey, $payload, now()->addMinutes(max(1, (int) config('services.open_meteo.cache_minutes', 30))));
        }

        return $this->parse($payload);
    }

    /**
     * Guarda la lectura actual del pronóstico como registro de temperatura y humedad.
     *
     * @param  WeatherForecast  $forecast
     */
    public function recordCurrentReading(Farm $farm, array $forecast): WeatherReading
    {
        $current = $forecast['current'];

        return WeatherReading::query()->withoutGlobalScopes()->updateOrCreate(
            [
                'farm_id' => $farm->id,
                'observed_at' => $current['observed_at']->startOfHour(),
                'source' => WeatherReading::SOURCE_FORECAST_SERVICE,
            ],
            [
                'temperature_c' => $current['temperature'],
                'relative_humidity' => $current['humidity'],
                'precipitation_mm' => $current['precipitation'],
                'wind_speed_kmh' => $current['wind_speed'],
                'weather_code' => $current['weather_code'],
            ],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requestForecast(float $latitude, float $longitude): ?array
    {
        try {
            $response = Http::acceptJson()
                ->timeout(5)
                ->retry(1, 300, throw: false)
                ->get((string) config('services.open_meteo.forecast_url'), [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m',
                    'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_speed_10m_max',
                    'timezone' => 'auto',
                    'past_days' => self::PAST_DAYS,
                    'forecast_days' => self::FORECAST_DAYS,
                ]);
        } catch (Throwable $exception) {
            Log::warning('No fue posible consultar Open-Meteo.', ['message' => $exception->getMessage()]);

            return null;
        }

        $payload = $response->json();

        if (! $response->successful() || ! is_array($payload) || ! isset($payload['current']['time'], $payload['daily']['time'])) {
            Log::warning('Open-Meteo devolvió una respuesta no válida.', ['status' => $response->status()]);

            return null;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return WeatherForecast
     */
    private function parse(array $payload): array
    {
        $current = $payload['current'];
        $localNow = CarbonImmutable::parse((string) $current['time'], 'UTC');
        $today = $localNow->startOfDay();
        $daily = $payload['daily'];

        $days = [];

        foreach ((array) $daily['time'] as $index => $date) {
            $day = CarbonImmutable::parse((string) $date, 'UTC')->startOfDay();
            $days[] = [
                'date' => $day,
                'is_past' => $day->lt($today),
                'is_today' => $day->equalTo($today),
                'weather_code' => self::nullableInt($daily['weather_code'][$index] ?? null),
                'temperature_max' => self::nullableFloat($daily['temperature_2m_max'][$index] ?? null),
                'temperature_min' => self::nullableFloat($daily['temperature_2m_min'][$index] ?? null),
                'precipitation_sum' => (float) ($daily['precipitation_sum'][$index] ?? 0),
                'precipitation_probability' => self::nullableInt($daily['precipitation_probability_max'][$index] ?? null),
                'wind_speed_max' => self::nullableFloat($daily['wind_speed_10m_max'][$index] ?? null),
            ];
        }

        $pastPrecipitation = array_sum(array_map(
            fn (array $day): float => $day['precipitation_sum'],
            array_filter($days, fn (array $day): bool => $day['is_past']),
        ));

        return [
            'current' => [
                'observed_at' => $localNow,
                'temperature' => (float) ($current['temperature_2m'] ?? 0),
                'apparent_temperature' => self::nullableFloat($current['apparent_temperature'] ?? null),
                'humidity' => self::nullableInt($current['relative_humidity_2m'] ?? null),
                'precipitation' => self::nullableFloat($current['precipitation'] ?? null),
                'wind_speed' => self::nullableFloat($current['wind_speed_10m'] ?? null),
                'weather_code' => self::nullableInt($current['weather_code'] ?? null),
            ],
            'today' => $today,
            'days' => $days,
            'past_precipitation_mm' => round($pastPrecipitation, 1),
            'fetched_at' => CarbonImmutable::now(),
        ];
    }

    private static function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }
}
