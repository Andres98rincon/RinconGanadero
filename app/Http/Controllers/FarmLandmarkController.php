<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFarmLandmarkRequest;
use App\Models\Farm;
use App\Models\FarmLandmark;
use App\Services\Geospatial\FarmMapData;
use App\Services\Geospatial\GeospatialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Infraestructura de la finca: bebederos, corrales, cercas, caminos, cultivos, etc.
 * Responde JSON al mapa inteligente y redirección al mapa sencillo de la ficha de la finca.
 */
class FarmLandmarkController extends Controller
{
    public function __construct(
        private GeospatialService $geometry,
        private FarmMapData $mapData,
    ) {}

    public function store(StoreFarmLandmarkRequest $request, Farm $farm): RedirectResponse|JsonResponse
    {
        $landmark = $farm->landmarks()->create($request->landmarkAttributes($this->measure(...)));
        $this->syncPhotos($request, $landmark);

        return $this->respond($request, $farm, 'Elemento agregado al mapa de la finca.', 201);
    }

    public function update(StoreFarmLandmarkRequest $request, Farm $farm, FarmLandmark $landmark): RedirectResponse|JsonResponse
    {
        $landmark->update($request->landmarkAttributes($this->measure(...)));
        $this->syncPhotos($request, $landmark);

        return $this->respond($request, $farm, 'Elemento actualizado.');
    }

    public function destroy(Request $request, Farm $farm, FarmLandmark $landmark): RedirectResponse|JsonResponse
    {
        $landmark->delete();

        return $this->respond($request, $farm, 'Elemento eliminado del mapa.');
    }

    /**
     * @param  array{type: string, coordinates: array<mixed>}  $geometry
     * @return array{latitude: float, longitude: float, length_m: float|null, area_m2: float|null}
     */
    private function measure(array $geometry): array
    {
        $centroid = $this->geometry->centroid($geometry);

        return [
            'latitude' => $centroid['latitude'],
            'longitude' => $centroid['longitude'],
            'length_m' => $geometry['type'] === 'LineString' ? round($this->geometry->lineLength($geometry['coordinates']), 2) : null,
            'area_m2' => in_array($geometry['type'], ['Polygon', 'MultiPolygon'], true) ? round($this->geometry->area($geometry), 2) : null,
        ];
    }

    private function syncPhotos(StoreFarmLandmarkRequest $request, FarmLandmark $landmark): void
    {
        foreach ($request->validated('remove_photos') ?? [] as $mediaId) {
            $landmark->getMedia('photos')->firstWhere('id', (int) $mediaId)?->delete();
        }

        foreach ($request->file('photos') ?? [] as $photo) {
            $landmark->addMedia($photo)->toMediaCollection('photos');
        }
    }

    private function respond(Request $request, Farm $farm, string $message, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'map' => $this->mapData->build($farm->fresh())], $status);
        }

        $target = $request->input('redirect_to') === 'map'
            ? route('farms.map', $farm)
            : route('farms.show', $farm).'#mapa-finca';

        return redirect()->to($target)->with('success', $message);
    }
}
