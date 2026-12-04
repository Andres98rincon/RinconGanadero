<?php

namespace App\Services\Geospatial;

use App\Models\Farm;

/**
 * Propiedades del suelo estimadas por ISRIC SoilGrids 2.0 (modelo global de 250 m, licencia CC BY 4.0).
 *
 * Son predicciones de un modelo estadístico, no mediciones: orientan la planeación pero no
 * reemplazan un análisis de suelo de laboratorio tomado en la finca.
 */
class SoilAnalysisService
{
    public const SOURCE = 'ISRIC SoilGrids 2.0 (CC BY 4.0)';

    public const RESOLUTION_M = 250;

    public const DISCLAIMER = 'Valores estimados por un modelo global de 250 m. No reemplazan un análisis de suelo de laboratorio.';

    /**
     * Propiedades consultadas, con su nombre y unidad final.
     *
     * @var array<string, array{label: string, unit: string}>
     */
    public const PROPERTIES = [
        'clay' => ['label' => 'Arcilla', 'unit' => '%'],
        'sand' => ['label' => 'Arena', 'unit' => '%'],
        'silt' => ['label' => 'Limo', 'unit' => '%'],
        'phh2o' => ['label' => 'pH en agua', 'unit' => ''],
        'soc' => ['label' => 'Carbono orgánico', 'unit' => 'g/kg'],
        'nitrogen' => ['label' => 'Nitrógeno total', 'unit' => 'g/kg'],
        'cec' => ['label' => 'Capacidad de intercambio catiónico', 'unit' => 'cmol(c)/kg'],
        'bdod' => ['label' => 'Densidad aparente', 'unit' => 'g/cm³'],
    ];

    /** Profundidades y su espesor en centímetros para promediar la capa arable. */
    public const DEPTHS = ['0-5cm' => 5, '5-15cm' => 10, '15-30cm' => 15];

    public function __construct(private GeospatialGateway $gateway) {}

    /**
     * @return array{latitude: float, longitude: float, has_data: bool, depths: array<string, array<string, float|null>>, topsoil: array<string, float|null>, texture: string|null, ph_class: string|null, organic_matter_class: string|null, notes: list<string>, source: string, resolution_m: int, disclaimer: string}|null
     */
    public function analyze(float $latitude, float $longitude, ?Farm $farm = null): ?array
    {
        $latitude = round($latitude, 4);
        $longitude = round($longitude, 4);
        $query = 'lon='.$longitude.'&lat='.$latitude
            .collect(array_keys(self::PROPERTIES))->map(fn (string $property): string => '&property='.$property)->implode('')
            .collect(array_keys(self::DEPTHS))->map(fn (string $depth): string => '&depth='.$depth)->implode('')
            .'&value=mean';

        $layers = $this->gateway->remember('soilgrids', 'properties', ['latitude' => $latitude, 'longitude' => $longitude], $farm, function () use ($query): ?array {
            $response = $this->gateway->http()->get((string) config('services.geospatial.soilgrids_url').'?'.$query);
            $layers = $response->json('properties.layers');

            return $response->successful() && is_array($layers) ? ['layers' => $layers] : null;
        });

        if ($layers === null) {
            return null;
        }

        $depths = $this->valuesByDepth($layers['layers']);
        $topsoil = $this->topsoilAverages($depths);
        $hasData = collect($topsoil)->filter(fn (?float $value): bool => $value !== null)->isNotEmpty();

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'has_data' => $hasData,
            'depths' => $depths,
            'topsoil' => $topsoil,
            'texture' => self::textureClass($topsoil['sand'] ?? null, $topsoil['silt'] ?? null, $topsoil['clay'] ?? null),
            'ph_class' => self::phClass($topsoil['phh2o'] ?? null),
            'organic_matter_class' => self::organicCarbonClass($topsoil['soc'] ?? null),
            'notes' => $hasData ? $this->notes($topsoil) : ['SoilGrids no tiene estimaciones para este punto (cuerpos de agua, zonas urbanas o roca).'],
            'source' => self::SOURCE,
            'resolution_m' => self::RESOLUTION_M,
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    /**
     * Clase textural USDA a partir de los porcentajes de arena, limo y arcilla.
     */
    public static function textureClass(?float $sand, ?float $silt, ?float $clay): ?string
    {
        if ($sand === null || $silt === null || $clay === null || $sand + $silt + $clay <= 0) {
            return null;
        }

        $total = $sand + $silt + $clay;
        [$sand, $silt, $clay] = [$sand * 100 / $total, $silt * 100 / $total, $clay * 100 / $total];

        return match (true) {
            $clay >= 40 && $silt >= 40 => 'Arcillo limoso',
            $clay >= 40 && $sand <= 45 => 'Arcilloso',
            $clay >= 35 && $sand > 45 => 'Arcillo arenoso',
            $clay >= 27 && $sand <= 20 => 'Franco arcillo limoso',
            $clay >= 27 && $sand <= 45 => 'Franco arcilloso',
            $clay >= 20 && $silt < 28 && $sand > 45 => 'Franco arcillo arenoso',
            $silt >= 80 && $clay < 12 => 'Limoso',
            $silt >= 50 => 'Franco limoso',
            $sand >= 85 && $silt + 1.5 * $clay < 15 => 'Arenoso',
            $sand >= 70 && $silt + 2 * $clay < 30 => 'Arenoso franco',
            $sand > 52 || ($clay < 7 && $silt < 50 && $sand > 43) => 'Franco arenoso',
            default => 'Franco',
        };
    }

    public static function phClass(?float $ph): ?string
    {
        return match (true) {
            $ph === null => null,
            $ph < 4.5 => 'Extremadamente ácido',
            $ph < 5.5 => 'Fuertemente ácido',
            $ph < 6.5 => 'Moderadamente ácido',
            $ph < 7.4 => 'Neutro',
            $ph < 8.4 => 'Alcalino',
            default => 'Fuertemente alcalino',
        };
    }

    public static function organicCarbonClass(?float $organicCarbonGramsPerKilogram): ?string
    {
        return match (true) {
            $organicCarbonGramsPerKilogram === null => null,
            $organicCarbonGramsPerKilogram < 10 => 'Bajo',
            $organicCarbonGramsPerKilogram < 20 => 'Medio',
            default => 'Alto',
        };
    }

    /**
     * @param  list<mixed>  $layers
     * @return array<string, array<string, float|null>>
     */
    private function valuesByDepth(array $layers): array
    {
        $depths = array_fill_keys(array_keys(self::DEPTHS), array_fill_keys(array_keys(self::PROPERTIES), null));

        foreach ($layers as $layer) {
            $name = is_array($layer) ? ($layer['name'] ?? null) : null;

            if (! is_string($name) || ! isset(self::PROPERTIES[$name])) {
                continue;
            }

            $factor = (float) ($layer['unit_measure']['d_factor'] ?? 1) ?: 1.0;

            foreach ($layer['depths'] ?? [] as $depth) {
                $label = $depth['label'] ?? null;
                $mean = $depth['values']['mean'] ?? null;

                if (is_string($label) && isset($depths[$label])) {
                    $depths[$label][$name] = is_numeric($mean) ? round((float) $mean / $factor, 2) : null;
                }
            }
        }

        return $depths;
    }

    /**
     * Promedio ponderado por espesor de 0 a 30 cm.
     *
     * @param  array<string, array<string, float|null>>  $depths
     * @return array<string, float|null>
     */
    private function topsoilAverages(array $depths): array
    {
        $averages = [];

        foreach (array_keys(self::PROPERTIES) as $property) {
            $weighted = 0.0;
            $thickness = 0;

            foreach (self::DEPTHS as $label => $centimeters) {
                $value = $depths[$label][$property] ?? null;

                if ($value !== null) {
                    $weighted += $value * $centimeters;
                    $thickness += $centimeters;
                }
            }

            $averages[$property] = $thickness > 0 ? round($weighted / $thickness, 2) : null;
        }

        return $averages;
    }

    /**
     * @param  array<string, float|null>  $topsoil
     * @return list<string>
     */
    private function notes(array $topsoil): array
    {
        $notes = [];
        $ph = $topsoil['phh2o'];
        $clay = $topsoil['clay'];
        $sand = $topsoil['sand'];
        $density = $topsoil['bdod'];

        if ($ph !== null && $ph < 5.5) {
            $notes[] = 'Suelo ácido: confirma con laboratorio la necesidad de encalado antes de establecer pasturas exigentes.';
        }

        if ($clay !== null && $clay >= 40) {
            $notes[] = 'Alto contenido de arcilla: riesgo de encharcamiento y compactación por pisoteo en época de lluvias.';
        }

        if ($sand !== null && $sand >= 70) {
            $notes[] = 'Suelo arenoso: retiene poca agua y nutrientes; vigila la cobertura en verano.';
        }

        if ($density !== null && $density >= 1.5) {
            $notes[] = 'Densidad aparente alta: posible compactación; revisa la carga animal en los potreros de esta zona.';
        }

        return $notes;
    }
}
