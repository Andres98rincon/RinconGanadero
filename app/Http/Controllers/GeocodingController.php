<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Convierte una dirección en coordenadas con Nominatim (OpenStreetMap). La consulta
 * se hace desde el servidor para identificar la aplicación y guardar el resultado en caché,
 * como exige la política de uso de Nominatim.
 */
class GeocodingController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        $query = Str::of($validated['q'])->squish()->toString();
        $cacheKey = 'geocoding:'.sha1(Str::lower($query));

        $results = Cache::get($cacheKey);

        if (! is_array($results)) {
            $results = $this->lookup($query);

            if ($results === null) {
                return response()->json(['message' => 'No fue posible consultar el buscador de direcciones. Intenta de nuevo en unos minutos.'], 503);
            }

            Cache::put($cacheKey, $results, now()->addDays(7));
        }

        return response()->json(['results' => $results]);
    }

    /**
     * @return list<array{label: string, latitude: float, longitude: float}>|null
     */
    private function lookup(string $query): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withUserAgent((string) config('services.nominatim.user_agent'))
                ->timeout(8)
                ->get((string) config('services.nominatim.search_url'), [
                    'q' => $query,
                    'format' => 'jsonv2',
                    'limit' => 5,
                    'accept-language' => 'es',
                ]);
        } catch (Throwable $exception) {
            Log::warning('No fue posible consultar Nominatim.', ['message' => $exception->getMessage()]);

            return null;
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return null;
        }

        return collect($response->json())
            ->filter(fn (mixed $place): bool => is_array($place) && is_numeric($place['lat'] ?? null) && is_numeric($place['lon'] ?? null))
            ->map(fn (array $place): array => [
                'label' => (string) ($place['display_name'] ?? $query),
                'latitude' => round((float) $place['lat'], 7),
                'longitude' => round((float) $place['lon'], 7),
            ])
            ->values()
            ->all();
    }
}
