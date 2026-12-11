<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Services\Billing\ModuleCatalog;
use App\Services\Voice\VoiceCommandParser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Registro por voz. Interpretar nunca guarda: devuelve una propuesta que la persona confirma, y el guardado
 * va a los formularios normales de la aplicación (reproducción, pesajes, leche, bitácora del animal) con
 * sus validaciones. El pesaje de un lote se guarda con el modo jornada, que aplica las reglas del pesaje
 * individual a cada animal.
 */
class VoiceCommandController extends Controller
{
    public function index(): View
    {
        return view('voice.index');
    }

    public function interpret(Request $request, VoiceCommandParser $parser): JsonResponse
    {
        $validated = $request->validate(['text' => ['required', 'string', 'max:500']]);

        return response()->json($this->serialize($parser->parse($validated['text'], $request->user())));
    }

    public function lotAnimals(Request $request, VoiceCommandParser $parser): JsonResponse
    {
        $this->ensureLotWeighingIsIncluded($request);
        $validated = $request->validate(['paddock_id' => ['required', 'integer']]);
        $animals = $parser->lotAnimals($request->user(), (int) $validated['paddock_id']);

        return response()->json(['animals' => $animals->map(fn (Animal $animal): array => [
            'id' => $animal->id,
            'label' => trim($animal->ear_tag.($animal->name ? ' · '.$animal->name : '')),
            'last_weight' => $animal->current_weight_kg !== null ? (float) $animal->current_weight_kg : null,
        ])->values()]);
    }

    public function lotEntry(Request $request, VoiceCommandParser $parser): JsonResponse
    {
        $this->ensureLotWeighingIsIncluded($request);
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:200'],
            'animal_ids' => ['required', 'array', 'max:500'],
            'animal_ids.*' => ['integer'],
        ]);

        return response()->json($parser->parseLotEntry($validated['text'], array_map('intval', $validated['animal_ids']), $request->user()));
    }

    /** Pesar un lote usa los potreros y guarda pesajes: el plan debe incluir ambos módulos. */
    private function ensureLotWeighingIsIncluded(Request $request): void
    {
        foreach (VoiceCommandParser::LOT_WEIGHING_MODULES as $module) {
            abort_unless($request->user()->hasModule($module), 403, 'Tu plan no incluye el módulo «'.ModuleCatalog::label($module).'».');
        }
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    private function serialize(array $proposal): array
    {
        $animal = $proposal['animal'] ?? null;

        if ($animal instanceof Animal) {
            $proposal['animal'] = ['id' => $animal->id, 'label' => trim($animal->ear_tag.($animal->name ? ' · '.$animal->name : '')), 'url' => route('animals.show', $animal)];
        }

        return $proposal;
    }
}
