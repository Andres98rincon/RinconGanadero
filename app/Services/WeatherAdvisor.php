<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Convierte el pronóstico en alertas y recomendaciones de manejo para el hato.
 *
 * @phpstan-import-type WeatherForecast from WeatherService
 * @phpstan-import-type WeatherDay from WeatherService
 *
 * @phpstan-type WeatherAlert array{kind: string, level: 'danger'|'warning'|'info', date: ?CarbonImmutable, title: string, message: string}
 * @phpstan-type WeatherRecommendation array{area: 'water'|'paddocks'|'herd', title: string, message: string}
 */
class WeatherAdvisor
{
    /** Lluvia diaria que se considera fuerte (mm). */
    public const HEAVY_RAIN_MM = 30.0;

    /** Lluvia diaria moderada que, con alta probabilidad, también genera aviso (mm). */
    public const MODERATE_RAIN_MM = 15.0;

    public const MODERATE_RAIN_PROBABILITY = 70;

    /** Lluvia acumulada de los últimos tres días que satura los potreros (mm). */
    public const SATURATED_SOIL_MM = 50.0;

    /** Lluvia de la última semana por debajo de la cual se considera tiempo seco (mm). */
    public const DRY_WEEK_MM = 5.0;

    public const HEAT_STRESS_CELSIUS = 32.0;

    public const EXTREME_HEAT_CELSIUS = 35.0;

    public const STRONG_WIND_KMH = 40.0;

    /** Días hacia adelante que se revisan para generar alertas. */
    public const ALERT_HORIZON_DAYS = 3;

    /**
     * Alertas ordenadas de la más grave a la más leve.
     *
     * @param  WeatherForecast  $forecast
     * @return list<WeatherAlert>
     */
    public function alerts(array $forecast): array
    {
        $alerts = [];
        $upcoming = $this->upcomingDays($forecast, self::ALERT_HORIZON_DAYS);

        foreach ($upcoming as $day) {
            $when = $this->dayLabel($day['date'], $forecast['today']);
            $rain = $day['precipitation_sum'];
            $probability = $day['precipitation_probability'];

            if ($rain >= self::HEAVY_RAIN_MM) {
                $alerts[] = $this->alert('heavy_rain', 'danger', $day['date'], "Lluvia fuerte {$when}", sprintf(
                    'Se esperan %s mm%s. Revisa drenajes y cauces, mueve el ganado de potreros bajos o inundables y protege el alimento y los insumos.',
                    $this->number($rain),
                    $probability !== null ? " ({$probability} % de probabilidad)" : '',
                ));
            } elseif ($rain >= self::MODERATE_RAIN_MM && ($probability ?? 0) >= self::MODERATE_RAIN_PROBABILITY) {
                $alerts[] = $this->alert('rain', 'warning', $day['date'], "Lluvia probable {$when}", sprintf(
                    'Se esperan %s mm con %d %% de probabilidad. Planea el pastoreo y las labores de campo con anticipación.',
                    $this->number($rain),
                    $probability,
                ));
            }

            if (($day['temperature_max'] ?? 0) >= self::EXTREME_HEAT_CELSIUS) {
                $alerts[] = $this->alert('heat', 'danger', $day['date'], "Calor extremo {$when}", sprintf(
                    'La temperatura llegará a %s °C. Revisa bebederos varias veces al día, garantiza sombra y evita mover el ganado en las horas de más calor.',
                    $this->number($day['temperature_max']),
                ));
            } elseif (($day['temperature_max'] ?? 0) >= self::HEAT_STRESS_CELSIUS) {
                $alerts[] = $this->alert('heat', 'warning', $day['date'], "Riesgo de estrés por calor {$when}", sprintf(
                    'Máxima de %s °C. Asegura agua fresca y sombra, y programa los manejos en horas frescas.',
                    $this->number($day['temperature_max']),
                ));
            }

            if (($day['wind_speed_max'] ?? 0) >= self::STRONG_WIND_KMH) {
                $alerts[] = $this->alert('wind', 'warning', $day['date'], "Vientos fuertes {$when}", sprintf(
                    'Ráfagas de hasta %s km/h. Revisa cercas, techos de corrales y árboles cerca de los potreros.',
                    $this->number($day['wind_speed_max']),
                ));
            }
        }

        $lastThreeDaysRain = array_sum(array_map(
            fn (array $day): float => $day['precipitation_sum'],
            array_slice(array_values(array_filter($forecast['days'], fn (array $day): bool => $day['is_past'])), -3),
        ));

        if ($lastThreeDaysRain >= self::SATURATED_SOIL_MM) {
            $alerts[] = $this->alert('saturated_soil', 'warning', $forecast['today'], 'Potreros con suelo saturado', sprintf(
                'Llovieron %s mm en los últimos tres días. Rota los potreros para evitar el pisoteo y la compactación, y vigila cojeras.',
                $this->number($lastThreeDaysRain),
            ));
        }

        if ($this->isDrySpell($forecast)) {
            $alerts[] = $this->alert('dry_spell', 'warning', $forecast['today'], 'Tiempo seco', sprintf(
                'Solo %s mm de lluvia en la última semana y poca lluvia prevista. Revisa el nivel de los bebederos y la disponibilidad de pasto.',
                $this->number($forecast['past_precipitation_mm']),
            ));
        }

        usort($alerts, fn (array $first, array $second): int => [$this->severity($second['level']), $first['date']?->timestamp ?? 0]
            <=> [$this->severity($first['level']), $second['date']?->timestamp ?? 0]);

        return $alerts;
    }

    /**
     * Alertas de lluvia fuerte para los próximos días, usadas en las notificaciones.
     *
     * @param  WeatherForecast  $forecast
     * @return list<WeatherAlert>
     */
    public function heavyRainAlerts(array $forecast, int $days = 1): array
    {
        $limit = $forecast['today']->addDays(max(0, $days));

        return array_values(array_filter(
            $this->alerts($forecast),
            fn (array $alert): bool => $alert['kind'] === 'heavy_rain' && $alert['date'] !== null && $alert['date']->lte($limit),
        ));
    }

    /**
     * Recomendaciones para revisar bebederos, potreros y el hato según el clima.
     *
     * @param  WeatherForecast  $forecast
     * @return list<WeatherRecommendation>
     */
    public function recommendations(array $forecast): array
    {
        $upcoming = $this->upcomingDays($forecast, self::ALERT_HORIZON_DAYS);
        $maximumTemperature = max(array_map(fn (array $day): float => $day['temperature_max'] ?? 0.0, $upcoming) ?: [0.0]);
        $upcomingRain = array_sum(array_map(fn (array $day): float => $day['precipitation_sum'], $upcoming));
        $humidity = $forecast['current']['humidity'] ?? 0;
        $recommendations = [];

        if ($maximumTemperature >= self::HEAT_STRESS_CELSIUS || $this->isDrySpell($forecast)) {
            $recommendations[] = ['area' => 'water', 'title' => 'Bebederos dos veces al día', 'message' => 'Con calor o sequía el consumo de agua sube hasta un 50 %. Revisa nivel, flotadores y limpieza en la mañana y en la tarde.'];
        } else {
            $recommendations[] = ['area' => 'water', 'title' => 'Revisión diaria de bebederos', 'message' => 'Verifica que el agua esté limpia y que los flotadores funcionen. Lava los bebederos al menos una vez por semana.'];
        }

        if ($upcomingRain >= self::MODERATE_RAIN_MM) {
            $recommendations[] = ['area' => 'water', 'title' => 'Agua turbia después de la lluvia', 'message' => 'La escorrentía arrastra barro y estiércol a jagüeyes y quebradas. Prefiere bebederos de tanque mientras el agua se aclara.'];
            $recommendations[] = ['area' => 'paddocks', 'title' => 'Potreros altos y con buen drenaje', 'message' => 'Antes de la lluvia lleva el ganado a potreros altos y revisa zanjas y desagües para evitar encharcamientos.'];
        } elseif ($this->isDrySpell($forecast)) {
            $recommendations[] = ['area' => 'paddocks', 'title' => 'Cuida la oferta de pasto', 'message' => 'Alarga el descanso de los potreros, ajusta la carga animal y considera suplementar con heno, ensilaje o sal mineralizada.'];
        } else {
            $recommendations[] = ['area' => 'paddocks', 'title' => 'Buen momento para rotar', 'message' => 'Aprovecha el clima estable para rotar potreros, reparar cercas y controlar malezas.'];
        }

        if ($humidity >= 80 && $maximumTemperature >= 28) {
            $recommendations[] = ['area' => 'herd', 'title' => 'Calor húmedo: vigila parásitos', 'message' => 'La humedad alta favorece moscas, garrapatas, cojeras y mastitis. Refuerza la higiene del ordeño y revisa patas y piel.'];
        } elseif ($maximumTemperature >= self::HEAT_STRESS_CELSIUS) {
            $recommendations[] = ['area' => 'herd', 'title' => 'Manejo en horas frescas', 'message' => 'Programa vacunaciones, pesajes y traslados temprano en la mañana o al final de la tarde.'];
        } else {
            $recommendations[] = ['area' => 'herd', 'title' => 'Observa el comportamiento', 'message' => 'Animales jadeando, agrupados o sin comer pueden indicar estrés por clima. Revisa al hato en cada recorrido.'];
        }

        return $recommendations;
    }

    /**
     * @param  WeatherForecast  $forecast
     * @return list<WeatherDay>
     */
    private function upcomingDays(array $forecast, int $days): array
    {
        return array_values(array_slice(array_filter($forecast['days'], fn (array $day): bool => ! $day['is_past']), 0, $days));
    }

    /**
     * @param  WeatherForecast  $forecast
     */
    private function isDrySpell(array $forecast): bool
    {
        $upcomingRain = array_sum(array_map(fn (array $day): float => $day['precipitation_sum'], $this->upcomingDays($forecast, self::ALERT_HORIZON_DAYS)));

        return $forecast['past_precipitation_mm'] < self::DRY_WEEK_MM && $upcomingRain < self::DRY_WEEK_MM;
    }

    /**
     * @param  'danger'|'warning'|'info'  $level
     * @return WeatherAlert
     */
    private function alert(string $kind, string $level, ?CarbonImmutable $date, string $title, string $message): array
    {
        return ['kind' => $kind, 'level' => $level, 'date' => $date, 'title' => $title, 'message' => $message];
    }

    private function severity(string $level): int
    {
        return ['danger' => 3, 'warning' => 2, 'info' => 1][$level] ?? 0;
    }

    private function dayLabel(CarbonImmutable $date, CarbonImmutable $today): string
    {
        return match ((int) round($today->diffInDays($date))) {
            0 => 'hoy',
            1 => 'mañana',
            default => 'el '.$date->locale('es')->translatedFormat('l j'),
        };
    }

    private function number(float $value): string
    {
        return number_format($value, $value == floor($value) ? 0 : 1, ',', '.');
    }
}
