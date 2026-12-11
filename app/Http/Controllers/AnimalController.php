<?php

namespace App\Http\Controllers;

use App\Exports\AnimalExport;
use App\Exports\AnimalTemplateExport;
use App\Http\Requests\AnimalRequest;
use App\Imports\AnimalImport;
use App\Models\Animal;
use App\Models\Breed;
use App\Models\Farm;
use App\Models\Paddock;
use App\Models\ReproductiveEvent;
use App\Models\Species;
use App\Services\AnimalGenealogy;
use App\Services\HeatCycleForecast;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Exceptions\LaravelExcelException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnimalController extends Controller
{
    /**
     * Campos del formulario que se guardan como archivos y no como columnas del animal.
     *
     * @var list<string>
     */
    private const MEDIA_FIELDS = ['photo', 'remove_photo', 'gallery_photos', 'gallery_taken_on', 'remove_gallery'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        $animals = Animal::query()
            ->with(['breed', 'farm', 'media'])
            ->when($filters['animal_id'] ?? null, fn ($query, int|string $animalId) => $query->whereKey($animalId))
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('ear_tag', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('microchip', 'like', "%{$search}%");
                });
            })
            ->when($filters['species'] ?? null, fn ($query, string $species) => $query->where('species', $species))
            ->when(
                $filters['status'] ?? 'active',
                fn ($query, string $status) => $status === 'all' ? $query : $query->where('status', $status),
            )
            ->when($filters['farm_id'] ?? null, fn ($query, int $farmId) => $query->where('farm_id', $farmId))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total' => Animal::count(),
            'active' => Animal::where('status', 'active')->count(),
            'females' => Animal::where('sex', 'female')->where('status', 'active')->count(),
            'births' => Animal::whereDate('birth_date', '>=', now()->startOfMonth())->count(),
        ];

        return view('animals.index', [
            'animals' => $animals,
            'filters' => $filters,
            'stats' => $stats,
            'speciesOptions' => Species::options(),
            'statusOptions' => Animal::STATUSES,
            'animalOptions' => Animal::query()->orderByRaw('COALESCE(name, ear_tag)')->get(['id', 'ear_tag', 'name']),
            'farms' => Farm::query()->orderBy('name')->get(['id', 'name', 'code', 'status']),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv', 'max:20480'],
        ]);
        $import = new AnimalImport($request->user());

        try {
            Excel::import($import, $validated['file']);
        } catch (LaravelExcelException|SpreadsheetException $exception) {
            report($exception);

            return to_route('animals.index')
                ->with('error', 'No se pudo procesar el archivo. Verifica que sea un Excel o CSV válido con la plantilla del sistema.');
        }

        $report = $import->report();

        activity('animals')
            ->causedBy($request->user())
            ->event('import')
            ->withProperties(['imported' => $report['imported'], 'failed' => $report['failed']])
            ->log('Importó animales desde un archivo');

        if ($report['imported'] === 0 && $report['failed'] === 0) {
            return to_route('animals.index')
                ->with('import_report', $report)
                ->with('error', 'El archivo no contiene filas de animales para importar.');
        }

        return to_route('animals.index')
            ->with('import_report', $report)
            ->with(
                $report['failed'] > 0 ? 'error' : 'success',
                "Importación terminada: {$report['imported']} animales cargados y {$report['failed']} filas con errores.",
            );
    }

    public function export(Request $request, string $format): BinaryFileResponse|RedirectResponse
    {
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        $filters = $this->validatedFilters($request);
        activity('animals')
            ->causedBy($request->user())
            ->event('export')
            ->withProperties(['format' => $format, 'filters' => $filters])
            ->log('Exportó animales');

        $writerType = $format === 'csv' ? ExcelWriter::CSV : ExcelWriter::XLSX;

        return Excel::download(
            new AnimalExport($filters),
            'animales-'.now()->format('Ymd-His').'.'.$format,
            $writerType,
        );
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new AnimalTemplateExport, 'plantilla-animales.xlsx', ExcelWriter::XLSX);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:16', 'regex:/^[A-Z0-9]+$/i'],
        ]);

        $animal = Animal::query()->where('qr_code', strtoupper($validated['code']))->firstOrFail();
        Gate::authorize('view', $animal);

        return to_route('animals.show', $animal);
    }

    public function resolveQr(string $qrCode): RedirectResponse
    {
        abort_unless(preg_match('/^[A-Z0-9]{16}$/', $qrCode) === 1, 404);

        $animal = Animal::query()->where('qr_code', $qrCode)->firstOrFail();
        Gate::authorize('view', $animal);

        return to_route('animals.show', $animal);
    }

    public function qrImage(Animal $animal): Response
    {
        Gate::authorize('view', $animal);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd)))
            ->writeString(route('animals.qr.resolve', $animal->qr_code));

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): View
    {
        return view('animals.form', $this->formData(selectedFarmId: $request->integer('farm_id') ?: null));
    }

    /**
     * Store a newly created resource in storage.
     */
    // public function store(AnimalRequest $request): RedirectResponse
    // {
    //     $animal = Animal::create($request->safe()->except(['photo', 'remove_photo']));

    //     if ($request->hasFile('photo')) {
    //         $animal->addMediaFromRequest('photo')->toMediaCollection('photo');
    //         activity('animals')
    //             ->causedBy($request->user())
    //             ->performedOn($animal)
    //             ->event('photo_added')
    //             ->log('Agregó una fotografía al animal');
    //     }

    //     return redirect()->route('animals.show', $animal)->with('success', 'Animal registrado correctamente.');
    // }

    public function store(AnimalRequest $request): RedirectResponse
    {
        $animal = Animal::create($this->animalAttributes($request));

        if ($request->hasFile('photo')) {
            $animal->addMediaFromRequest('photo')
                ->toMediaCollection('photo');

            activity('animals')
                ->causedBy($request->user())
                ->performedOn($animal)
                ->event('photo_added')
                ->log('Agregó una fotografía al animal');
        }

        $this->syncDevelopmentGallery($request, $animal);

        return redirect()
            ->route('animals.show', $animal)
            ->with('success', 'Animal registrado correctamente.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Animal $animal): View
    {
        $animal->load(['breed', 'farm', 'paddock', 'dam', 'sire', 'media']);
        $movements = $animal->movements()
            ->with(['fromFarm:id,name,code', 'toFarm:id,name,code', 'fromPaddock:id,name,code', 'toPaddock:id,name,code'])
            ->latest('movement_date')
            ->latest('id')
            ->limit(10)
            ->get();
        $events = $this->fieldLog($animal);
        $reproductiveEvents = collect();
        $productionStats = null;

        if ($animal->species === 'bovine' && $animal->sex === 'female') {
            $reproductiveEvents = $animal->reproductiveEvents()
                ->with(['sireAnimal', 'calves'])
                ->latest('event_date')
                ->latest('id')
                ->limit(5)
                ->get();
            $productionStats = [
                'month_total' => $animal->productionRecords()
                    ->whereBetween('record_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->sum('total_liters'),
                'record_count' => $animal->productionRecords()->count(),
            ];
        }

        $heatForecast = $animal->species === 'bovine' && $animal->sex === 'female' && $animal->status === 'active'
            ? app(HeatCycleForecast::class)->forecast($reproductiveEvents->first(), $animal->reproductive_status)
            : null;

        $genealogy = app(AnimalGenealogy::class);
        $pedigree = $genealogy->pedigree($animal);
        $offspring = $genealogy->offspring($animal);

        return view('animals.show', compact('animal', 'events', 'movements', 'reproductiveEvents', 'productionStats', 'heatForecast', 'pedigree', 'offspring'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Animal $animal): View
    {
        $animal->load('media');

        return view('animals.form', $this->formData($animal));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(AnimalRequest $request, Animal $animal): RedirectResponse
    {
        $animal->update($this->animalAttributes($request, $animal));

        if ($request->hasFile('photo')) {
            $animal->addMediaFromRequest('photo')->toMediaCollection('photo');
            activity('animals')
                ->causedBy($request->user())
                ->performedOn($animal)
                ->event('photo_updated')
                ->log('Actualizó la fotografía del animal');
        } elseif ($request->boolean('remove_photo')) {
            $animal->clearMediaCollection('photo');
            activity('animals')
                ->causedBy($request->user())
                ->performedOn($animal)
                ->event('photo_removed')
                ->log('Eliminó la fotografía del animal');
        }

        $this->syncDevelopmentGallery($request, $animal);

        if ($animal->reproductiveEvents()->exists()) {
            $animal->syncReproductiveStatus();
        }

        return redirect()->route('animals.show', $animal)->with('success', 'Ficha actualizada correctamente.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Animal $animal): RedirectResponse
    {
        $animal->delete();

        return redirect()->route('animals.index')->with('success', 'Animal retirado del inventario.');
    }

    private function formData(?Animal $animal = null, ?int $selectedFarmId = null): array
    {
        return [
            'animal' => $animal,
            'selectedFarmId' => $selectedFarmId,
            'breeds' => Breed::query()->orderBy('species')->orderBy('name')->get(),
            'farms' => Farm::query()->orderBy('name')->get(['id', 'name', 'code', 'status']),
            'paddocks' => Paddock::query()
                ->where(fn ($query) => $query->where('status', 'active')->when($animal?->paddock_id, fn ($query, int $paddockId) => $query->orWhereKey($paddockId)))
                ->orderBy('name')
                ->get(['id', 'farm_id', 'name', 'code']),
            'speciesOptions' => Species::options(),
            'parentAnimals' => Animal::query()
                ->when($animal, fn ($query) => $query->whereKeyNot($animal->getKey()))
                ->orderBy('ear_tag')
                ->get(['id', 'ear_tag', 'name', 'species', 'sex']),
        ];
    }

    /**
     * Datos del animal sin los archivos; la ubicación textual sigue al potrero elegido.
     *
     * @return array<string, mixed>
     */
    private function animalAttributes(AnimalRequest $request, ?Animal $animal = null): array
    {
        $attributes = $request->safe()->except(self::MEDIA_FIELDS);
        $paddockId = $attributes['paddock_id'] ?? null;

        if ($paddockId) {
            $attributes['location'] = Paddock::query()->whereKey($paddockId)->value('name');
        } elseif (filled($attributes['location'] ?? null)) {
            $attributes['location'] = trim($attributes['location']);
        } elseif (! $animal || $animal->paddock_id || (int) $animal->farm_id !== (int) ($attributes['farm_id'] ?? 0)) {
            $attributes['location'] = null;
        } else {
            unset($attributes['location']);
        }

        $attributes['paddock_id'] = $paddockId ?: null;

        return $attributes;
    }

    /**
     * Elimina las fotos de desarrollo marcadas y agrega las nuevas con su fecha de toma.
     */
    private function syncDevelopmentGallery(AnimalRequest $request, Animal $animal): void
    {
        $removedIds = array_map('intval', (array) $request->validated('remove_gallery', []));

        if ($removedIds !== []) {
            $animal->getMedia('gallery')->whereIn('id', $removedIds)->each->delete();
        }

        $takenOn = $request->validated('gallery_taken_on') ?: today()->toDateString();

        foreach ((array) $request->file('gallery_photos', []) as $photo) {
            $animal->addMedia($photo)
                ->withCustomProperties(['taken_on' => $takenOn])
                ->toMediaCollection('gallery');
        }

        if ($removedIds !== [] || $request->hasFile('gallery_photos')) {
            activity('animals')
                ->causedBy($request->user())
                ->performedOn($animal)
                ->event('gallery_updated')
                ->log('Actualizó la galería de desarrollo del animal');
        }
    }

    /**
     * @return array{q?: string|null, species?: string|null, status?: string|null, farm_id?: int|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'animal_id' => ['nullable', 'integer'],
            'species' => ['nullable', Rule::in(array_keys(Species::options()))],
            'status' => ['nullable', Rule::in([...array_keys(Animal::STATUSES), 'all'])],
            'farm_id' => ['nullable', 'integer', Rule::exists('farms', 'id')->where(fn ($query) => $query
                ->whereNull('deleted_at')
                ->whereIn('id', $request->user()->accessibleFarmIdsQuery()))],
        ]);
    }

    /**
     * Bitácora única del animal: eventos de campo y eventos reproductivos en una sola línea de tiempo.
     *
     * @return LengthAwarePaginator<int, array{source: string, id: int, event_type: string, type_label: string, event_date: Carbon, title: string, description: string|null, weight_kg: string|null, cost: string|null, due_date: Carbon|null}>
     */
    private function fieldLog(Animal $animal): LengthAwarePaginator
    {
        $fieldEvents = DB::table('animal_events')
            ->where('animal_id', $animal->id)
            ->selectRaw("'field' as source, id, event_type, event_date, title, description, weight_kg, cost, due_date, NULL as diagnosis_result, NULL as sire_name, 0 as calves_count");
        $reproductiveEvents = DB::table('reproductive_events')
            ->where('animal_id', $animal->id)
            ->selectRaw("'reproduction' as source, id, event_type, event_date, NULL as title, notes as description, NULL as weight_kg, NULL as cost, expected_calving_date as due_date, diagnosis_result, sire_name, (SELECT COUNT(*) FROM reproductive_event_calves WHERE reproductive_event_calves.reproductive_event_id = reproductive_events.id) as calves_count");

        return DB::query()
            ->fromSub($fieldEvents->unionAll($reproductiveEvents), 'field_log')
            ->orderByDesc('event_date')
            ->orderByDesc('source')
            ->orderByDesc('id')
            ->paginate(10)
            ->through(function (object $entry): array {
                $isReproductive = $entry->source === 'reproduction';
                $calves = (int) $entry->calves_count;

                return [
                    'source' => $entry->source,
                    'id' => (int) $entry->id,
                    'event_type' => $entry->event_type,
                    'type_label' => $isReproductive
                        ? (ReproductiveEvent::TYPES[$entry->event_type] ?? 'Reproducción')
                        : (AnimalEventController::TYPES[$entry->event_type] ?? 'Evento'),
                    'event_date' => Carbon::parse($entry->event_date),
                    'title' => $isReproductive ? match (true) {
                        $entry->diagnosis_result === 'pregnant' => 'Preñada',
                        $entry->diagnosis_result === 'not_pregnant' => 'Diagnóstico negativo',
                        $entry->event_type === 'calving' => $calves.' '.($calves === 1 ? 'cría nacida' : 'crías nacidas'),
                        filled($entry->sire_name) => 'Reproductor: '.$entry->sire_name,
                        default => ReproductiveEvent::TYPES[$entry->event_type] ?? 'Evento reproductivo',
                    } : (string) $entry->title,
                    'description' => $entry->description,
                    'weight_kg' => $entry->weight_kg,
                    'cost' => $entry->cost,
                    'due_date' => $entry->due_date ? Carbon::parse($entry->due_date) : null,
                ];
            });
    }
}
