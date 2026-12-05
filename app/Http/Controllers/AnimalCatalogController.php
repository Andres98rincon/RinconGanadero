<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\Species;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Catálogo tipo revista: una página por animal activo con su foto principal y la galería de desarrollo.
 */
class AnimalCatalogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'farm_id' => ['nullable', 'integer', Rule::exists('farms', 'id')->where(fn ($query) => $query
                ->whereNull('deleted_at')
                ->whereIn('id', $request->user()->accessibleFarmIdsQuery()))],
            'species' => ['nullable', Rule::in(array_keys(Species::options()))],
            'sex' => ['nullable', Rule::in(['female', 'male'])],
        ]);

        $animals = Animal::query()
            ->where('status', 'active')
            ->with(['breed:id,name', 'farm:id,name', 'paddock:id,name', 'dam:id,ear_tag,name', 'sire:id,ear_tag,name', 'media'])
            ->when($filters['farm_id'] ?? null, fn ($query, int $farmId) => $query->where('farm_id', $farmId))
            ->when($filters['species'] ?? null, fn ($query, string $species) => $query->where('species', $species))
            ->when($filters['sex'] ?? null, fn ($query, string $sex) => $query->where('sex', $sex))
            ->orderByRaw('COALESCE(name, ear_tag)')
            ->paginate(12)
            ->withQueryString();

        return view('animals.catalog', [
            'animals' => $animals,
            'filters' => $filters,
            'farms' => Farm::query()->orderBy('name')->get(['id', 'name']),
            'speciesOptions' => Species::options(),
        ]);
    }
}
