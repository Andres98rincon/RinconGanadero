<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateFarmBoundaryRequest;
use App\Models\Farm;
use App\Services\Geospatial\FarmMapData;
use App\Services\Geospatial\GeospatialService;
use App\Services\Geospatial\SatelliteMapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Mapa inteligente de la finca: vista a pantalla completa, lindero, reporte imprimible y GeoJSON.
 */
class FarmMapController extends Controller
{
    public function __construct(
        private FarmMapData $mapData,
        private GeospatialService $geometry,
        private SatelliteMapService $layers,
    ) {}

    /**
     * Abre el mapa de la primera finca activa a la que el usuario tiene acceso.
     */
    public function index(): RedirectResponse
    {
        $farm = Farm::query()->where('status', 'active')->orderBy('name')->first()
            ?? Farm::query()->orderBy('name')->first();

        if ($farm === null) {
            return redirect()->route('farms.index')->with('error', 'Primero registra una finca para ver su mapa.');
        }

        return redirect()->route('farms.map', $farm);
    }

    public function show(Farm $farm): View
    {
        return view('farm-maps.show', [
            'farm' => $farm,
            'farms' => Farm::query()->orderBy('name')->get(['id', 'name', 'status']),
            'mapData' => $this->mapData->build($farm),
            'baseLayers' => $this->layers->baseLayers(),
            'dataSources' => $this->layers->dataSources(),
            'canManageMap' => auth()->user()->can('manageMap', $farm),
        ]);
    }

    public function report(Farm $farm): View
    {
        return view('farm-maps.report', [
            'farm' => $farm,
            'mapData' => $this->mapData->build($farm),
            'baseLayers' => $this->layers->baseLayers(),
            'dataSources' => $this->layers->dataSources(),
            'generatedAt' => now(),
        ]);
    }

    public function export(Farm $farm): Response
    {
        $fileName = 'mapa-'.Str::slug($farm->name).'-'.now()->format('Y-m-d').'.geojson';

        return response(json_encode($this->mapData->exportGeoJson($farm), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 200, [
            'Content-Type' => 'application/geo+json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
        ]);
    }

    public function updateBoundary(UpdateFarmBoundaryRequest $request, Farm $farm): JsonResponse
    {
        $geometry = $request->geometry();
        $measurements = $this->geometry->measurements($geometry);
        $source = $request->validated('source');

        $attributes = [
            'boundary_geojson' => $geometry,
            'boundary_source' => $source,
            'boundary_area_m2' => $measurements['area_m2'],
            'boundary_perimeter_m' => $measurements['perimeter_m'],
            'boundary_updated_at' => now(),
            'property_registration_number' => $request->validated('property_registration_number', $farm->property_registration_number),
        ];

        if ($source === 'cadastral') {
            $attributes += [
                'cadastral_code' => $request->validated('cadastral_code'),
                'cadastral_previous_code' => $request->validated('cadastral_previous_code'),
                'cadastral_area_m2' => $request->validated('cadastral_area_m2', $measurements['area_m2']),
            ];
        }

        if ($request->boolean('update_area')) {
            $attributes['area_hectares'] = round($measurements['area_m2'] / 10_000, 2);
        }

        if (! $farm->hasCoordinates()) {
            $attributes['latitude'] = $measurements['centroid']['latitude'];
            $attributes['longitude'] = $measurements['centroid']['longitude'];
        }

        $farm->update($attributes);

        return response()->json([
            'message' => $source === 'cadastral'
                ? 'Lindero catastral guardado como referencia.'
                : 'Lindero guardado. Es una delimitación aproximada, no un lindero certificado.',
            'map' => $this->mapData->build($farm->fresh()),
        ]);
    }

    public function destroyBoundary(Farm $farm): JsonResponse
    {
        $farm->update([
            'boundary_geojson' => null,
            'boundary_source' => null,
            'boundary_area_m2' => null,
            'boundary_perimeter_m' => null,
            'boundary_updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Lindero eliminado del mapa.',
            'map' => $this->mapData->build($farm->fresh()),
        ]);
    }
}
