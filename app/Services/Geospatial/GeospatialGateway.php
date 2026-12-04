<?php

namespace App\Services\Geospatial;

use App\Models\Farm;
use App\Models\GeospatialQueryLog;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Punto único de salida hacia los servicios geoespaciales externos: identifica la aplicación,
 * guarda en caché las respuestas correctas y deja un registro de cada consulta.
 * Nunca envía datos personales del usuario a los proveedores.
 */
class GeospatialGateway
{
    public function http(): PendingRequest
    {
        return Http::acceptJson()
            ->withUserAgent((string) config('services.geospatial.user_agent'))
            ->timeout((int) config('services.geospatial.timeout', 12))
            ->retry(2, 400, fn (Throwable $exception): bool => $exception instanceof ConnectionException, throw: false);
    }

    /**
     * Devuelve la respuesta en caché o ejecuta la consulta. Las respuestas nulas (fallos) no se guardan.
     *
     * @template TResult of array
     *
     * @param  array<string, mixed>  $parameters
     * @param  Closure(): (TResult|null)  $fetch
     * @return TResult|null
     */
    public function remember(string $provider, string $operation, array $parameters, ?Farm $farm, Closure $fetch, ?int $ttlSeconds = null): ?array
    {
        $cacheKey = 'geo:'.$provider.':'.$operation.':'.sha1((string) json_encode($parameters));
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            $this->log($provider, $operation, $parameters, $farm, true, true, $this->countOf($cached), 0, null);

            return $cached;
        }

        $startedAt = hrtime(true);

        try {
            $result = $fetch();
            $error = $result === null ? 'Respuesta vacía o inválida del proveedor.' : null;
        } catch (Throwable $exception) {
            Log::warning('Falló una consulta geoespacial externa.', ['provider' => $provider, 'operation' => $operation, 'message' => $exception->getMessage()]);
            $result = null;
            $error = Str::limit($exception->getMessage(), 480);
        }

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        if ($result !== null) {
            Cache::put($cacheKey, $result, $ttlSeconds ?? (int) config('services.geospatial.cache_days', 30) * 86_400);
        }

        $this->log($provider, $operation, $parameters, $farm, $result !== null, false, $result === null ? null : $this->countOf($result), $durationMs, $error);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function log(string $provider, string $operation, array $parameters, ?Farm $farm, bool $successful, bool $fromCache, ?int $resultCount, int $durationMs, ?string $error): void
    {
        try {
            GeospatialQueryLog::query()->create([
                'user_id' => Auth::id(),
                'farm_id' => $farm?->getKey(),
                'provider' => $provider,
                'operation' => $operation,
                'parameters' => $parameters,
                'successful' => $successful,
                'from_cache' => $fromCache,
                'result_count' => $resultCount,
                'duration_ms' => $durationMs,
                'error' => $error,
            ]);
        } catch (Throwable $exception) {
            Log::warning('No se pudo registrar la consulta geoespacial.', ['message' => $exception->getMessage()]);
        }
    }

    /**
     * @param  array<mixed>  $result
     */
    private function countOf(array $result): int
    {
        foreach (['features', 'parcels', 'points', 'cells', 'layers'] as $key) {
            if (isset($result[$key]) && is_array($result[$key])) {
                return count($result[$key]);
            }
        }

        return 1;
    }
}
