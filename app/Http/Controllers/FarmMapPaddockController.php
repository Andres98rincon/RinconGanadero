<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveMapPaddockRequest;
use App\Models\Farm;
use App\Models\Paddock;
use App\Services\Geospatial\FarmMapData;
use App\Services\Geospatial\GeospatialService;
use Illuminate\Http\JsonResponse;

/**
 * Potreros dibujados sobre el mapa. Reutiliza el modelo Paddock: el polígono es un atributo más del potrero.
 */
class FarmMapPaddockController extends Controller
{
    /** Tolerancia en metros entre el borde del potrero y el lindero de la finca. */
    public const BOUNDARY_TOLERANCE_M = 5.0;

    public function __construct(
        private FarmMapData $mapData,
        private GeospatialService $geometry,
    ) {}

    public function store(SaveMapPaddockRequest $request, Farm $farm): JsonResponse
    {
        $attributes = $this->geometryAttributes($request, $farm);

        if ($attributes instanceof JsonResponse) {
            return $attributes;
        }

        $farm->paddocks()->create($attributes + $request->safe()->only(['name', 'code', 'capacity']) + [
            'status' => $request->validated('status', 'active'),
        ]);

        return $this->respond($farm, 'Potrero creado desde el mapa.', 201);
    }

    public function update(SaveMapPaddockRequest $request, Farm $farm, Paddock $paddock): JsonResponse
    {
        $attributes = $this->geometryAttributes($request, $farm);

        if ($attributes instanceof JsonResponse) {
            return $attributes;
        }

        $paddock->update($attributes + $request->safe()->only(['name', 'code', 'capacity', 'status']));

        return $this->respond($farm, 'Potrero actualizado en el mapa.');
    }

    public function destroyBoundary(Farm $farm, Paddock $paddock): JsonResponse
    {
        $paddock->update(['boundary_geojson' => null, 'boundary_area_m2' => null, 'boundary_outside_farm' => false]);

        return $this->respond($farm, 'Se quitó el polígono del potrero. El potrero sigue registrado.');
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function geometryAttributes(SaveMapPaddockRequest $request, Farm $farm): array|JsonResponse
    {
        $geometry = $request->geometry();
        $outside = false;

        if ($farm->hasBoundary()) {
            $outsideVertices = $this->geometry->verticesOutside($farm->boundary_geojson, $geometry, self::BOUNDARY_TOLERANCE_M);
            $outside = $outsideVertices !== [];

            if ($outside && ! $request->boolean('allow_outside')) {
                return response()->json([
                    'message' => 'El potrero se sale del lindero de la finca.',
                    'errors' => ['geometry' => [count($outsideVertices).' vértice(s) quedan fuera del lindero. Ajusta el polígono o confirma que quieres guardarlo así.']],
                    'outside_vertices' => $outsideVertices,
                    'requires_confirmation' => true,
                ], 422);
            }
        }

        $measurements = $this->geometry->measurements($geometry);

        $attributes = [
            'boundary_geojson' => $geometry,
            'boundary_area_m2' => $measurements['area_m2'],
            'boundary_outside_farm' => $outside,
            'area_hectares' => round($measurements['area_m2'] / 10_000, 2),
            'latitude' => $measurements['centroid']['latitude'],
            'longitude' => $measurements['centroid']['longitude'],
        ];

        if ($request->exists('color')) {
            $attributes['color'] = $request->validated('color');
        }

        return $attributes;
    }

    private function respond(Farm $farm, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'map' => $this->mapData->build($farm->fresh())], $status);
    }
}
