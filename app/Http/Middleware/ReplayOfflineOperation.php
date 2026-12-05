<?php

namespace App\Http\Middleware;

use App\Exceptions\OfflineReplayAbortedException;
use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\Farm;
use App\Models\MilkProductionRecord;
use App\Models\OfflineSyncOperation;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Reenvío de formularios capturados sin conexión.
 *
 * El dispositivo guarda el formulario tal cual y, al volver la conexión, lo envía a la misma ruta
 * con la cabecera X-Offline-Operation. Así se reutilizan los controladores, validaciones y permisos
 * existentes; este middleware solo añade lo propio de la sincronización:
 *
 * - Idempotencia: el UUID del dispositivo es la llave de offline_sync_operations y todo corre en una
 *   transacción, de modo que un reintento nunca aplica la operación dos veces.
 * - Aislamiento por finca: el registro debe pertenecer a la finca con la que se capturó.
 * - Conflictos por campo en ediciones: si otro dispositivo cambió el mismo campo, no se sobrescribe.
 * - Fusión: los campos que el dispositivo no tocó conservan el valor actual del servidor.
 */
class ReplayOfflineOperation
{
    /**
     * Rutas que aceptan operaciones sin conexión.
     *
     * @var array<int, string>
     */
    public const ROUTES = [
        'animals.store',
        'animals.update',
        'animals.events.store',
        'animals.production.store',
        'weights.store',
        'milk-production.store',
        'reproduction.store',
        'animal-movements.store',
        'finance.transactions.store',
        'farms.landmarks.store',
        'farms.landmarks.update',
        'farms.map.boundary.update',
        'farms.map.paddocks.store',
        'farms.map.paddocks.update',
    ];

    /**
     * Ediciones con detección de conflictos: parámetro de ruta del registro editado.
     *
     * @var array<string, string>
     */
    public const CONFLICT_CHECKED_ROUTES = [
        'animals.update' => 'animal',
    ];

    private const HTTP_CODES = [
        OfflineSyncOperation::STATUS_SYNCED => 200,
        OfflineSyncOperation::STATUS_INVALID => 422,
        OfflineSyncOperation::STATUS_DENIED => 403,
    ];

    private const FLASH_KEYS = ['success', 'error', 'warning', 'status', 'errors', '_old_input'];

    public function handle(Request $request, Closure $next): Response
    {
        $operationId = $request->header('X-Offline-Operation');

        if ($operationId === null) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $routeName = (string) $request->route()?->getName();
        $deviceId = (string) $request->header('X-Offline-Device');
        $farmId = filter_var($request->header('X-Offline-Farm'), FILTER_VALIDATE_INT) ?: null;

        if (! Str::isUuid($operationId) || ! preg_match('/^[A-Za-z0-9-]{8,64}$/', $deviceId) || $farmId === null) {
            return $this->result($operationId, 'invalid', 422, 'La operación sin conexión llegó incompleta.');
        }

        if (! in_array($routeName, self::ROUTES, true)) {
            return $this->result($operationId, OfflineSyncOperation::STATUS_DENIED, 403, 'Esta acción no se puede sincronizar desde el modo sin conexión.');
        }

        $existing = OfflineSyncOperation::query()->find($operationId);

        if ($existing?->user_id !== null && $existing->user_id !== $user->id) {
            return $this->result($operationId, OfflineSyncOperation::STATUS_DENIED, 403, 'La operación pertenece a otro usuario.');
        }

        if ($existing?->status === OfflineSyncOperation::STATUS_SYNCED || $this->isLegacyDuplicate($operationId)) {
            return $this->result($operationId, OfflineSyncOperation::STATUS_SYNCED, 200, null, ['duplicate' => true, 'resource_id' => $existing?->resource_id]);
        }

        if (! $user->canAccessFarm($farmId) || ! $this->belongsToFarm($request, $farmId)) {
            return $this->result($operationId, OfflineSyncOperation::STATUS_DENIED, 403, 'El registro no pertenece a la finca con la que se capturó o ya no tienes acceso a ella. No se envió para no mezclar fincas.');
        }

        $attributes = [
            'user_id' => $user->id,
            'device_id' => $deviceId,
            'farm_id' => $farmId,
            'route_name' => $routeName,
            'method' => $request->method(),
            'captured_at' => $this->capturedAt($request),
        ];

        $conflict = $this->detectConflict($request, $routeName);

        if ($conflict !== null && ! $request->boolean('_offline_force')) {
            OfflineSyncOperation::query()->updateOrCreate(['id' => $operationId], $attributes + [
                'status' => OfflineSyncOperation::STATUS_CONFLICT,
                'response_status' => 409,
                'message' => 'Otro usuario o dispositivo cambió este registro mientras trabajabas sin conexión.',
                'payload' => $this->storablePayload($request),
                'server_values' => $conflict,
            ]);

            return $this->result($operationId, OfflineSyncOperation::STATUS_CONFLICT, 409, 'Otro usuario o dispositivo cambió estos datos mientras trabajabas sin conexión. Elige qué versión conservar.', ['fields' => $conflict]);
        }

        $isForced = $conflict !== null;
        $this->mergeUntouchedFields($request, $routeName);
        $request->request->remove('_offline_original');
        $request->request->remove('_offline_force');

        try {
            $response = DB::transaction(function () use ($request, $next, $operationId, $attributes, $existing, $isForced): Response {
                $existing?->delete();
                OfflineSyncOperation::query()->create($attributes + ['id' => $operationId, 'status' => OfflineSyncOperation::STATUS_PROCESSING]);

                $response = $next($request);

                if ($response->getStatusCode() >= 500 || in_array($response->getStatusCode(), [401, 419, 429], true)) {
                    throw new OfflineReplayAbortedException($response);
                }

                [$status, $message, $extra] = $this->interpret($request, $response);

                OfflineSyncOperation::query()->whereKey($operationId)->update([
                    'status' => $status,
                    'response_status' => $response->getStatusCode(),
                    'resource_id' => $extra['resource_id'] ?? null,
                    'message' => $message === null ? null : Str::limit($message, 490),
                    'payload' => $status === OfflineSyncOperation::STATUS_SYNCED ? null : $this->storablePayload($request),
                    'resolution' => $isForced && $status === OfflineSyncOperation::STATUS_SYNCED ? OfflineSyncOperation::RESOLUTION_APPLIED_DEVICE : null,
                    'resolved_at' => $isForced ? now() : null,
                    'updated_at' => now(),
                ]);

                return $this->result($request->header('X-Offline-Operation'), $status, self::HTTP_CODES[$status], $message, $extra);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->result($operationId, OfflineSyncOperation::STATUS_SYNCED, 200, null, ['duplicate' => true]);
        } catch (OfflineReplayAbortedException $exception) {
            return in_array($exception->response->getStatusCode(), [401, 419, 429], true)
                ? $exception->response
                : $this->result($operationId, 'retry', 503, 'El servidor no pudo guardar el registro. Se reintentará automáticamente.');
        }

        $this->clearFlash($request);

        return $response;
    }

    /**
     * El registro del dispositivo debe pertenecer a la finca con la que se capturó: la finca enviada,
     * los animales indicados y los registros de la ruta (animal, finca, potrero o punto del mapa).
     */
    private function belongsToFarm(Request $request, int $farmId): bool
    {
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof Farm && $parameter->id !== $farmId) {
                return false;
            }

            if ($parameter instanceof Model && ! $parameter instanceof Farm && $parameter->getAttribute('farm_id') !== null && (int) $parameter->getAttribute('farm_id') !== $farmId) {
                return false;
            }
        }

        $animalIds = collect([$request->input('animal_id'), ...(array) $request->input('animal_ids', [])])
            ->filter(fn (mixed $id): bool => filled($id) && is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique();

        if ($animalIds->isNotEmpty()) {
            $farmIds = Animal::query()->withoutGlobalScopes()->whereKey($animalIds)->pluck('farm_id')->unique();

            return $farmIds->count() === 1 && (int) $farmIds->first() === $farmId;
        }

        $routeAnimal = $request->route('animal');

        if ($request->filled('farm_id') && ! $routeAnimal instanceof Animal) {
            return $request->integer('farm_id') === $farmId;
        }

        if ($request->filled('to_farm_id') && ! $request->filled('farm_id')) {
            return $request->integer('to_farm_id') === $farmId;
        }

        return true;
    }

    /**
     * Compara el valor original que vio el dispositivo con el valor actual del servidor, solo en los
     * campos que el dispositivo cambió. Un cambio del servidor en otro campo no es conflicto.
     *
     * @return array<int, array{field: string, original: mixed, device: mixed, server: mixed}>|null
     */
    private function detectConflict(Request $request, string $routeName): ?array
    {
        $model = $this->editedModel($request, $routeName);
        $original = $request->input('_offline_original');

        if (! $model instanceof Model || ! is_array($original)) {
            return null;
        }

        $fields = [];

        foreach ($original as $field => $originalValue) {
            if (! is_string($field) || ! array_key_exists($field, $model->getAttributes())) {
                continue;
            }

            $serverValue = $this->formValue($model->getAttribute($field));
            $deviceValue = $this->normalize($request->input($field));

            if ($this->normalize($originalValue) !== $this->normalize($serverValue) && $deviceValue !== $this->normalize($serverValue)) {
                $fields[] = ['field' => $field, 'original' => $originalValue, 'device' => $request->input($field), 'server' => $serverValue];
            }
        }

        return $fields === [] ? null : $fields;
    }

    /**
     * Los campos que el dispositivo no modificó toman el valor actual del servidor, para no
     * sobrescribir con datos viejos lo que otro dispositivo cambió entretanto.
     */
    private function mergeUntouchedFields(Request $request, string $routeName): void
    {
        $model = $this->editedModel($request, $routeName);
        $original = $request->input('_offline_original');

        if (! $model instanceof Model || ! is_array($original)) {
            return;
        }

        foreach (array_keys($request->request->all()) as $field) {
            if (array_key_exists($field, $original) || ! array_key_exists($field, $model->getAttributes())) {
                continue;
            }

            $request->request->set($field, $this->formValue($model->getAttribute($field)));
        }
    }

    private function editedModel(Request $request, string $routeName): ?Model
    {
        $parameter = self::CONFLICT_CHECKED_ROUTES[$routeName] ?? null;
        $model = $parameter === null ? null : $request->route($parameter);

        return $model instanceof Model ? $model->fresh() : null;
    }

    /**
     * @return array{0: string, 1: ?string, 2: array<string, mixed>}
     */
    private function interpret(Request $request, Response $response): array
    {
        $code = $response->getStatusCode();
        $session = $request->hasSession() ? $request->session() : null;
        $sessionErrors = $session?->get('errors');

        if ($code === 422) {
            $errors = $response instanceof JsonResponse ? (array) ($response->getData(true)['errors'] ?? []) : [];

            return [OfflineSyncOperation::STATUS_INVALID, collect($errors)->flatten()->first() ?? 'Los datos no son válidos.', ['errors' => $errors]];
        }

        if (in_array($code, [403, 404], true)) {
            return [OfflineSyncOperation::STATUS_DENIED, 'No tienes permiso para registrar esta información o el registro ya no existe.', []];
        }

        if ($code >= 400) {
            return [OfflineSyncOperation::STATUS_INVALID, 'El servidor rechazó la operación.', []];
        }

        if ($sessionErrors !== null && method_exists($sessionErrors, 'any') && $sessionErrors->any()) {
            $errors = $sessionErrors->getBag('default')->toArray();

            return [OfflineSyncOperation::STATUS_INVALID, collect($errors)->flatten()->first(), ['errors' => $errors]];
        }

        $location = $response instanceof RedirectResponse ? $response->getTargetUrl() : null;
        $resourceId = null;

        if ($location !== null && $request->route()?->getName() === 'animals.store' && preg_match('#/animals/(\d+)(?:[/?\#]|$)#', $location, $matches)) {
            $resourceId = (int) $matches[1];
        } elseif ($response instanceof JsonResponse) {
            $resourceId = data_get($response->getData(true), 'id');
        }

        return [OfflineSyncOperation::STATUS_SYNCED, null, array_filter(['resource_id' => is_numeric($resourceId) ? (int) $resourceId : null, 'location' => $location])];
    }

    /**
     * Operaciones de la versión anterior del modo offline quedaron marcadas en la propia tabla.
     */
    private function isLegacyDuplicate(string $operationId): bool
    {
        return AnimalEvent::query()->withoutGlobalScopes()->where('offline_id', $operationId)->exists()
            || MilkProductionRecord::query()->withoutGlobalScopes()->where('offline_id', $operationId)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function storablePayload(Request $request): array
    {
        return collect($request->request->all())
            ->except(['_token', '_method', 'password', 'password_confirmation'])
            ->map(fn (mixed $value): mixed => is_string($value) ? Str::limit($value, 2000) : $value)
            ->all();
    }

    private function capturedAt(Request $request): ?Carbon
    {
        try {
            $capturedAt = Carbon::parse((string) $request->header('X-Offline-Captured-At'));

            return $capturedAt->isFuture() ? now() : $capturedAt;
        } catch (Throwable) {
            return null;
        }
    }

    private function formValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof CarbonInterface => $value->toDateString(),
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \BackedEnum => $value->value,
            default => $value,
        };
    }

    private function normalize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
        }

        return is_scalar($value) ? trim((string) $value) : json_encode($value);
    }

    private function clearFlash(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::FLASH_KEYS);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function result(?string $operationId, string $status, int $code, ?string $message, array $extra = []): JsonResponse
    {
        return response()->json(array_filter([
            'id' => $operationId,
            'status' => $status,
            'message' => $message,
            ...$extra,
        ], fn (mixed $value): bool => $value !== null), $code)->header('Cache-Control', 'no-store');
    }
}
