<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Models\OfflineSyncOperation;
use App\Services\OfflineSnapshotService;
use App\Services\OfflineSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfflineSyncController extends Controller
{
    public const MAX_OPERATIONS_PER_REQUEST = 50;

    public function __construct(private OfflineSyncService $offlineSyncService) {}

    /**
     * Descarga de una finca para el dispositivo: completa la primera vez y luego solo los cambios.
     */
    public function snapshot(Request $request, OfflineSnapshotService $snapshots): JsonResponse
    {
        $validated = $request->validate([
            'farm_id' => ['required', 'integer'],
            'since' => ['nullable', 'date'],
        ]);

        abort_unless($request->user()->canAccessFarm((int) $validated['farm_id']), 403);

        $farm = Farm::query()->findOrFail($validated['farm_id']);

        return response()
            ->json($snapshots->build($request->user(), $farm, OfflineSnapshotService::parseSince($validated['since'] ?? null)))
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    /**
     * Historial de sincronización del usuario: conflictos abiertos y operaciones recientes.
     */
    public function operations(Request $request): JsonResponse
    {
        $operations = OfflineSyncOperation::query()
            ->where('user_id', $request->user()->id)
            ->latest('updated_at')
            ->limit(50)
            ->get(['id', 'device_id', 'farm_id', 'route_name', 'status', 'message', 'server_values', 'captured_at', 'resolution', 'resolved_at', 'updated_at']);

        return response()->json(['operations' => $operations])->header('Cache-Control', 'no-store');
    }

    /**
     * El usuario decide conservar la versión del servidor: se cierra el conflicto sin aplicar el cambio
     * del dispositivo, pero el registro original queda guardado en el historial.
     */
    public function resolve(Request $request, string $operation): JsonResponse
    {
        $record = OfflineSyncOperation::query()
            ->whereKey($operation)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if ($record->status !== OfflineSyncOperation::STATUS_SYNCED) {
            $record->update([
                'resolution' => OfflineSyncOperation::RESOLUTION_KEPT_SERVER,
                'resolved_at' => now(),
            ]);
        }

        return response()->json(['id' => $record->id, 'status' => $record->status, 'resolution' => $record->resolution]);
    }

    /**
     * Lightweight heartbeat used by the device to confirm real connectivity,
     * an active session and a fresh CSRF token before sending its queue.
     */
    public function status(Request $request): JsonResponse
    {
        return response()
            ->json([
                'online' => true,
                'user_id' => $request->user()->id,
                'csrf_token' => csrf_token(),
                'server_time' => now()->toIso8601String(),
                'farms' => Farm::query()->whereIn('id', $request->user()->accessibleFarmIdsQuery())->orderBy('name')->get(['id', 'name']),
            ])
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    public function sync(Request $request): JsonResponse
    {
        $operations = $request->validate([
            'operations' => ['required', 'array', 'max:'.self::MAX_OPERATIONS_PER_REQUEST],
            'operations.*.id' => ['required', 'uuid', 'distinct'],
            'operations.*.type' => ['required', Rule::in(OfflineSyncService::TYPES)],
            'operations.*.animal_id' => ['required', 'integer'],
            'operations.*.payload' => ['required', 'array'],
        ])['operations'];

        $results = array_map(
            fn (array $operation): array => $this->offlineSyncService->process($request->user(), $operation),
            $operations,
        );

        return response()->json(['results' => $results]);
    }
}
