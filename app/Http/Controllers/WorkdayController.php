<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\Paddock;
use App\Services\Billing\ModuleCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modo jornada: una sola tarea (pesar, vacunar, desparasitar…) aplicada a muchos animales en la manga.
 * Se marca cada animal leyendo su chapeta con la cámara, escribiéndola o dictándola, y al final se guarda
 * todo junto con las mismas reglas de la bitácora del animal y del pesaje individual.
 */
class WorkdayController extends Controller
{
    public const TASKS = [
        'weighing' => ['label' => 'Pesaje', 'icon' => '⚖️', 'title' => 'Pesaje registrado'],
        'vaccination' => ['label' => 'Vacunación', 'icon' => '💉', 'title' => 'Vacuna'],
        'deworming' => ['label' => 'Desparasitación', 'icon' => '🪱', 'title' => 'Desparasitación'],
        'treatment' => ['label' => 'Tratamiento', 'icon' => '💊', 'title' => 'Tratamiento'],
        'health_check' => ['label' => 'Revisión sanitaria', 'icon' => '🩺', 'title' => 'Revisión sanitaria'],
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $tasks = collect(self::TASKS)
            ->filter(fn (array $task, string $type): bool => $this->canRecord($request, $type))
            ->all();

        return view('workday.index', [
            'tasks' => $tasks,
            'farms' => Farm::query()->orderBy('name')->get(['id', 'name']),
            'paddocks' => $user->hasModule('paddocks') ? Paddock::query()->orderBy('name')->get(['id', 'name', 'farm_id']) : collect(),
            'animals' => Animal::query()
                ->whereIn('farm_id', $user->accessibleFarmIds())
                ->where('status', 'active')
                ->orderBy('ear_tag')
                ->get(['id', 'ear_tag', 'name', 'farm_id', 'paddock_id', 'current_weight_kg', 'sex'])
                ->map(fn (Animal $animal): array => [
                    'id' => $animal->id,
                    'tag' => $animal->ear_tag,
                    'name' => $animal->name,
                    'farm' => $animal->farm_id,
                    'paddock' => $animal->paddock_id,
                    'weight' => $animal->current_weight_kg !== null ? (float) $animal->current_weight_kg : null,
                ])
                ->values(),
        ]);
    }

    /**
     * Guarda la jornada completa. Si una fila no es válida no se guarda ninguna, para que no queden
     * jornadas a medias; el mismo identificador de jornada nunca se guarda dos veces.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workday_id' => ['nullable', 'uuid'],
            'event_type' => ['required', Rule::in(array_keys(self::TASKS))],
            'event_date' => ['required', 'date', 'before_or_equal:today'],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:10000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'due_date' => ['nullable', 'date', 'after_or_equal:event_date'],
            'rows' => ['required', 'array', 'min:1', 'max:1000'],
            'rows.*.animal_id' => ['required', 'integer', 'distinct'],
            'rows.*.weight_kg' => [Rule::requiredIf($request->input('event_type') === 'weighing'), 'nullable', 'numeric', 'min:0.01', 'max:99999.99'],
        ], [
            'rows.required' => 'Marca al menos un animal antes de guardar.',
            'rows.*.animal_id.distinct' => 'Un animal quedó repetido en la jornada.',
            'rows.*.weight_kg.required' => 'Falta el peso de uno de los animales.',
            'rows.*.weight_kg.min' => 'El peso debe ser mayor que cero.',
            'due_date.after_or_equal' => 'La próxima dosis no puede ser antes de la fecha de la jornada.',
        ]);

        // El modo jornada es un módulo de pago; el pesaje de un lote dictado por voz también guarda por aquí.
        abort_unless(
            $request->user()->hasModule('workday') || ($validated['event_type'] === 'weighing' && $request->user()->hasModule('voice')),
            403,
            'El módulo «'.ModuleCatalog::label('workday').'» no está incluido en tu plan.',
        );

        if (! $this->canRecord($request, $validated['event_type'])) {
            abort(403, $validated['event_type'] === 'weighing' && ! $request->user()->hasModule('weights')
                ? 'Tu plan no incluye el módulo de pesajes.'
                : 'Tu usuario no tiene permiso para registrar esta tarea.');
        }

        if (filled($validated['workday_id'] ?? null) && Cache::has("workday:{$validated['workday_id']}")) {
            return response()->json(Cache::get("workday:{$validated['workday_id']}"));
        }

        $animals = Animal::query()->whereKey(array_column($validated['rows'], 'animal_id'))->get()->keyBy('id');
        $errors = [];

        foreach ($validated['rows'] as $index => $row) {
            $animal = $animals[$row['animal_id']] ?? null;

            if ($animal === null) {
                $errors["rows.{$index}.animal_id"] = ['Uno de los animales no pertenece a tus fincas.'];
            } elseif ($animal->status !== 'active') {
                $errors["rows.{$index}.animal_id"] = ["{$animal->ear_tag} ya no está activo en el inventario."];
            } elseif ($animal->birth_date?->greaterThan($validated['event_date'])) {
                $errors["rows.{$index}.animal_id"] = ["La fecha de la jornada es anterior al nacimiento de {$animal->ear_tag}."];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $task = self::TASKS[$validated['event_type']];
        $title = filled($validated['title'] ?? null) ? $validated['title'] : $task['title'];

        DB::transaction(function () use ($validated, $animals, $title): void {
            foreach ($validated['rows'] as $row) {
                $animal = $animals[$row['animal_id']];
                $event = $animal->events()->create([
                    'event_type' => $validated['event_type'],
                    'event_date' => $validated['event_date'],
                    'title' => $title,
                    'description' => $validated['description'] ?? null,
                    'weight_kg' => $row['weight_kg'] ?? null,
                    'cost' => $validated['cost'] ?? null,
                    'due_date' => $validated['due_date'] ?? null,
                ]);

                if ($event->weight_kg !== null) {
                    $animal->syncCurrentWeightFromEvents(preserveLaterSnapshot: true);
                }
            }
        });

        $count = count($validated['rows']);
        activity('animals')->causedBy($request->user())->event('workday')
            ->withProperties(['event_type' => $validated['event_type'], 'count' => $count])
            ->log("Registró la jornada «{$title}» para {$count} animales");

        $response = [
            'message' => match (true) {
                $validated['event_type'] === 'weighing' => $count === 1 ? 'Guardamos 1 pesaje.' : "Guardamos {$count} pesajes.",
                default => "Guardamos «{$title}» en ".($count === 1 ? '1 animal.' : "{$count} animales."),
            },
            'count' => $count,
            'url' => $validated['event_type'] === 'weighing'
                ? route('weights.index')
                : route('animals.show', $validated['rows'][0]['animal_id']),
        ];

        if (filled($validated['workday_id'] ?? null)) {
            Cache::put("workday:{$validated['workday_id']}", $response, now()->addDays(2));
        }

        return response()->json($response);
    }

    private function canRecord(Request $request, string $type): bool
    {
        $user = $request->user();

        return $type === 'weighing'
            ? $user->can('weights.create') && $user->hasModule('weights')
            : $user->can('animals.update');
    }
}
