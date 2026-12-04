<?php

namespace App\Console\Commands;

use App\Models\Farm;
use App\Services\WeatherService;
use Illuminate\Console\Command;

class RecordFarmWeather extends Command
{
    protected $signature = 'weather:record';

    protected $description = 'Guarda la temperatura y la humedad actuales de cada finca con ubicación registrada';

    public function handle(WeatherService $weather): int
    {
        $recorded = 0;
        $failed = 0;

        Farm::query()
            ->where('status', 'active')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->each(function (Farm $farm) use ($weather, &$recorded, &$failed): void {
                $forecast = $weather->forecastFor($farm);

                if ($forecast === null) {
                    $failed++;

                    return;
                }

                $weather->recordCurrentReading($farm, $forecast);
                $recorded++;
            });

        $this->info("{$recorded} lecturas de clima guardadas.".($failed > 0 ? " {$failed} fincas sin respuesta del servicio." : ''));

        return self::SUCCESS;
    }
}
