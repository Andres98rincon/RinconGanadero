<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Services\Geospatial\CadastralService;
use App\Services\Geospatial\GeospatialService;
use App\Services\Geospatial\OpenStreetMapService;
use App\Services\Geospatial\SoilAnalysisService;
use App\Services\Geospatial\TerrainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Consultas del mapa a servicios gratuitos externos. Todas pasan por el servidor para no exponer
 * al navegador a varios proveedores, aplicar caché, límite de peticiones y registro de consultas.
 */
class GeospatialLookupController extends Controller
{
    private const UNAVAILABLE = 'El servicio externo no respondió. Intenta de nuevo en unos minutos.';

    /** Recuadro máximo admitido para consultas por área (~11 km de lado). */
    private const MAX_BOUNDS_SPAN = 0.1;

    public function __construct(private GeospatialService $geometry) {}

    public function cadastre(Request $request, Farm $farm, CadastralService $cadastre): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required_without_all:latitude,longitude', 'nullable', 'string', 'max:40'],
            'latitude' => ['required_without:code', 'nullable', 'numeric', 'between:-4.5,16.5'],
            'longitude' => ['required_without:code', 'nullable', 'numeric', 'between:-82.5,-66'],
        ], [
            'code.required_without_all' => 'Escribe el número predial o selecciona un punto en el mapa.',
            'latitude.between' => 'El punto está fuera de Colombia.',
            'longitude.between' => 'El punto está fuera de Colombia.',
        ]);

        try {
            $parcels = filled($validated['code'] ?? null)
                ? $cadastre->findByCode($validated['code'], $farm)
                : $cadastre->findAtPoint((float) $validated['latitude'], (float) $validated['longitude'], $farm);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['code' => [$exception->getMessage()]]], 422);
        }

        if ($parcels === null) {
            return response()->json(['message' => 'El catastro del IGAC no respondió. Intenta de nuevo en unos minutos.'], 503);
        }

        return response()->json([
            'parcels' => $parcels,
            'message' => $parcels === []
                ? 'No se encontró el predio en la base catastral pública del IGAC. Puede que el municipio tenga otro gestor catastral (por ejemplo Antioquia, Bogotá, Cali o Montería); en ese caso dibuja el lindero o impórtalo en GeoJSON.'
                : null,
        ]);
    }

    public function cadastreInBounds(Request $request, Farm $farm, CadastralService $cadastre): JsonResponse
    {
        $bounds = $this->validatedBounds($request);
        $parcels = $cadastre->findInBounds($bounds, $farm);

        if ($parcels === null) {
            return response()->json(['message' => self::UNAVAILABLE], 503);
        }

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => array_map(fn (array $parcel): array => [
                'type' => 'Feature',
                'geometry' => $parcel['geometry'],
                'properties' => collect($parcel)->except('geometry')->all(),
            ], $parcels),
        ]);
    }

    public function terrainProfile(Request $request, Farm $farm, TerrainService $terrain): JsonResponse
    {
        $request->validate(['line' => ['required', 'array']], ['line.required' => 'Traza una línea en el mapa.']);

        try {
            $line = $this->geometry->normalizeLine($request->input('line'));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['line' => [$exception->getMessage()]]], 422);
        }

        if ($this->geometry->lineLength($line['coordinates']) > 30_000) {
            return response()->json(['message' => 'La línea es demasiado larga (máximo 30 km).', 'errors' => ['line' => ['La línea es demasiado larga (máximo 30 km).']]], 422);
        }

        $profile = $terrain->profile($line, $farm);

        return $profile === null
            ? response()->json(['message' => self::UNAVAILABLE], 503)
            : response()->json($profile);
    }

    public function terrainGrid(Request $request, Farm $farm, TerrainService $terrain): JsonResponse
    {
        $customBounds = $request->hasAny(['west', 'south', 'east', 'north']);
        $bounds = $customBounds ? $this->validatedBounds($request) : $this->farmBounds($farm);

        if ($bounds === null) {
            return response()->json(['message' => 'Ubica la finca o dibuja su lindero para calcular el relieve.'], 422);
        }

        $grid = $terrain->grid($bounds, $farm);

        if ($grid === null) {
            return response()->json(['message' => self::UNAVAILABLE], 503);
        }

        $cells = collect($grid['cells']);

        // Con lindero, solo se analizan las celdas cuyo centro cae dentro de la finca.
        if (! $customBounds && $farm->hasBoundary()) {
            $inside = $cells->filter(fn (array $cell): bool => $this->geometry->containsPoint($farm->boundary_geojson, [$cell['longitude'], $cell['latitude']]));
            $cells = $inside->isNotEmpty() ? $inside : $cells;
        }

        $elevations = $cells->pluck('elevation_m')->filter(fn (?float $value): bool => $value !== null);
        $grid['cells'] = $cells
            ->map(fn (array $cell): array => $cell + ['slope_class' => TerrainService::slopeClass($cell['slope_percent'])])
            ->values()
            ->all();
        $grid['min_m'] = $elevations->min();
        $grid['max_m'] = $elevations->max();

        return response()->json($grid);
    }

    public function soil(Request $request, Farm $farm, SoilAnalysisService $soils): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-4.5,16.5'],
            'longitude' => ['required', 'numeric', 'between:-82.5,-66'],
        ]);

        $analysis = $soils->analyze((float) $validated['latitude'], (float) $validated['longitude'], $farm);

        return $analysis === null
            ? response()->json(['message' => 'SoilGrids no respondió. Es un servicio gratuito en fase beta; intenta más tarde.'], 503)
            : response()->json($analysis + ['labels' => SoilAnalysisService::PROPERTIES]);
    }

    public function openStreetMap(Farm $farm, OpenStreetMapService $openStreetMap): JsonResponse
    {
        $bounds = $this->farmBounds($farm, 0.01);

        if ($bounds === null) {
            return response()->json(['message' => 'Ubica la finca para consultar ríos, quebradas y vías.'], 422);
        }

        $features = $openStreetMap->hydrographyAndRoads($bounds, $farm);

        return $features === null
            ? response()->json(['message' => self::UNAVAILABLE], 503)
            : response()->json($features);
    }

    /**
     * @return array{west: float, south: float, east: float, north: float}
     */
    private function validatedBounds(Request $request): array
    {
        $validated = $request->validate([
            'west' => ['required', 'numeric', 'between:-82.5,-66'],
            'east' => ['required', 'numeric', 'between:-82.5,-66', 'gt:west'],
            'south' => ['required', 'numeric', 'between:-4.5,16.5'],
            'north' => ['required', 'numeric', 'between:-4.5,16.5', 'gt:south'],
        ]);

        $bounds = array_map('floatval', $validated);

        if ($bounds['east'] - $bounds['west'] > self::MAX_BOUNDS_SPAN || $bounds['north'] - $bounds['south'] > self::MAX_BOUNDS_SPAN) {
            abort(response()->json(['message' => 'Acerca más el mapa para consultar esta capa.'], 422));
        }

        return $bounds;
    }

    /**
     * Recuadro del lindero o, si no hay, uno de ~1 km alrededor de la ubicación de la finca.
     *
     * @return array{west: float, south: float, east: float, north: float}|null
     */
    private function farmBounds(Farm $farm, float $margin = 0.0): ?array
    {
        if ($farm->hasBoundary()) {
            $bounds = $this->geometry->bounds($farm->boundary_geojson);
        } elseif ($farm->hasCoordinates()) {
            $bounds = [
                'west' => (float) $farm->longitude - 0.0045,
                'south' => (float) $farm->latitude - 0.0045,
                'east' => (float) $farm->longitude + 0.0045,
                'north' => (float) $farm->latitude + 0.0045,
            ];
        } else {
            return null;
        }

        return [
            'west' => $bounds['west'] - $margin,
            'south' => $bounds['south'] - $margin,
            'east' => $bounds['east'] + $margin,
            'north' => $bounds['north'] + $margin,
        ];
    }
}
