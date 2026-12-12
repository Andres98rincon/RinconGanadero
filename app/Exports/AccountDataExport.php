<?php

namespace App\Exports;

use App\Http\Controllers\AnimalEventController;
use App\Imports\AnimalImport;
use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\AnimalMovement;
use App\Models\AnimalValuation;
use App\Models\CalendarReminder;
use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Models\MilkProductionRecord;
use App\Models\Paddock;
use App\Models\ReproductiveEvent;
use App\Models\Scopes\FarmAccessScope;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Archivo "Mis datos": toda la información de una cuenta en un Excel, una hoja por tipo de registro
 * (derecho de acceso de la Ley 1581 de 2012 y portabilidad de la información del ganadero).
 *
 * La cuenta es dueña de sus fincas; todo lo demás cuelga de esas fincas o de sus animales. Por eso cada consulta
 * se limita a las fincas de la cuenta y no al alcance del usuario que descarga: el administrador recibe toda la
 * información de su cuenta, incluida la archivada, y nunca la de otras cuentas.
 */
class AccountDataExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly Tenant $tenant) {}

    /**
     * @return array<int, AccountDataSheet|AccountSummarySheet>
     */
    public function sheets(): array
    {
        $sheets = [
            $this->farmsSheet(),
            $this->paddocksSheet(),
            $this->animalsSheet(),
            $this->healthAndWeightsSheet(),
            $this->reproductionSheet(),
            $this->milkSheet(),
            $this->movementsSheet(),
            $this->financeSheet(),
            $this->valuationsSheet(),
            $this->remindersSheet(),
            $this->usersSheet(),
        ];

        return [$this->summarySheet($sheets), ...$sheets];
    }

    /**
     * @param  array<int, AccountDataSheet>  $sheets
     */
    private function summarySheet(array $sheets): AccountSummarySheet
    {
        $rows = [
            ['Mis datos — '.config('app.name')],
            [],
            ['Cuenta', $this->tenant->name],
            ['Descargado el', now()->format('Y-m-d H:i')],
            [],
            ['Hoja', 'Registros'],
        ];

        foreach ($sheets as $sheet) {
            $rows[] = [$sheet->title(), (clone $sheet->query())->count()];
        }

        return new AccountSummarySheet($rows);
    }

    private function farmsSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Fincas',
            $this->unscoped(Farm::query())->withTrashed()->where('tenant_id', $this->tenant->getKey())->orderBy('id'),
            ['Código', 'Nombre', 'Dirección', 'Municipio', 'Departamento', 'Latitud', 'Longitud', 'Área (ha)', 'Código catastral', 'Matrícula inmobiliaria', 'Encargado', 'Teléfono', 'Correo', 'Estado', 'Notas', 'Archivada'],
            fn (Farm $farm): array => [
                $farm->code, $farm->name, $farm->address, $farm->municipality, $farm->province,
                $farm->latitude, $farm->longitude, $farm->area_hectares, $farm->cadastral_code,
                $farm->property_registration_number, $farm->manager_name, $farm->phone, $farm->email,
                Farm::STATUSES[$farm->status] ?? $farm->status, $farm->notes, $this->yesNo($farm->trashed()),
            ],
        );
    }

    private function paddocksSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Potreros',
            $this->unscoped(Paddock::query())->withTrashed()
                ->whereIn('farm_id', $this->farmIds())
                ->with(['farm' => fn ($query) => $this->unscoped($query)->withTrashed()])
                ->orderBy('id'),
            ['Finca', 'Código', 'Nombre', 'Área (ha)', 'Capacidad (animales)', 'Días de descanso objetivo', 'Días máximos de ocupación', 'Último abonado', 'Última fumigación', 'Estado', 'Notas', 'Archivado'],
            fn (Paddock $paddock): array => [
                $paddock->farm?->name, $paddock->code, $paddock->name, $paddock->area_hectares, $paddock->capacity,
                $paddock->rest_days_target, $paddock->max_occupation_days, $this->date($paddock->last_fertilized_at),
                $this->date($paddock->last_fumigated_at), Paddock::STATUSES[$paddock->status] ?? $paddock->status,
                $paddock->notes, $this->yesNo($paddock->trashed()),
            ],
        );
    }

    private function animalsSheet(): AccountDataSheet
    {
        $animalExport = new AnimalExport;
        $unscopedWithTrashed = fn ($query) => $this->unscoped($query)->withTrashed();

        return new AccountDataSheet(
            'Animales',
            $this->unscoped(Animal::query())->withTrashed()
                ->whereIn('farm_id', $this->farmIds())
                ->with(['breed', 'farm' => $unscopedWithTrashed, 'paddock' => $unscopedWithTrashed, 'dam' => $unscopedWithTrashed, 'sire' => $unscopedWithTrashed])
                ->orderBy('id'),
            [...AnimalImport::DISPLAY_HEADINGS, 'Archivado'],
            fn (Animal $animal): array => [...$animalExport->map($animal), $this->yesNo($animal->trashed())],
        );
    }

    private function healthAndWeightsSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Sanidad y pesajes',
            $this->withAnimal($this->unscoped(AnimalEvent::query())->whereIn('animal_id', $this->animalIds()))->orderBy('event_date')->orderBy('id'),
            ['Fecha', 'Arete', 'Animal', 'Tipo', 'Título', 'Descripción', 'Peso (kg)', 'Costo', 'Próxima fecha'],
            fn (AnimalEvent $event): array => [
                $this->date($event->event_date), $event->animal?->ear_tag, $event->animal?->name,
                AnimalEventController::TYPES[$event->event_type] ?? $event->event_type, $event->title,
                $event->description, $event->weight_kg, $event->cost, $this->date($event->due_date),
            ],
        );
    }

    private function reproductionSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Reproducción',
            $this->withAnimal($this->unscoped(ReproductiveEvent::query())->whereIn('animal_id', $this->animalIds()))
                ->with(['sireAnimal' => fn ($query) => $this->unscoped($query)->withTrashed()])
                ->orderBy('event_date')->orderBy('id'),
            ['Fecha', 'Arete', 'Animal', 'Evento', 'Reproductor', 'Código de pajilla', 'Técnico', 'Diagnóstico', 'Parto probable', 'Dificultad del parto', 'Semanas de gestación', 'Notas'],
            fn (ReproductiveEvent $event): array => [
                $this->date($event->event_date), $event->animal?->ear_tag, $event->animal?->name,
                ReproductiveEvent::TYPES[$event->event_type] ?? $event->event_type,
                $event->sireAnimal?->ear_tag ?? $event->sire_name, $event->semen_code, $event->technician,
                ['pregnant' => 'Preñada', 'not_pregnant' => 'No preñada'][$event->diagnosis_result] ?? $event->diagnosis_result,
                $this->date($event->expected_calving_date), $event->calving_difficulty, $event->gestation_weeks, $event->notes,
            ],
        );
    }

    private function milkSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Producción de leche',
            $this->withAnimal($this->unscoped(MilkProductionRecord::query())->whereIn('animal_id', $this->animalIds()))->orderBy('record_date')->orderBy('id'),
            ['Fecha', 'Arete', 'Animal', 'Mañana (L)', 'Tarde (L)', 'Total del día (L)', 'Notas'],
            fn (MilkProductionRecord $record): array => [
                $this->date($record->record_date), $record->animal?->ear_tag, $record->animal?->name,
                $record->morning_liters, $record->evening_liters,
                round((float) $record->morning_liters + (float) $record->evening_liters, 2), $record->notes,
            ],
        );
    }

    private function movementsSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Compras, ventas y traslados',
            $this->unscoped(AnimalMovement::query())
                ->where(fn (Builder $query) => $query
                    ->whereIn('animal_id', $this->animalIds())
                    ->orWhereIn('from_farm_id', $this->farmIds())
                    ->orWhereIn('to_farm_id', $this->farmIds()))
                ->orderBy('movement_date')->orderBy('id'),
            ['Fecha', 'Movimiento', 'Arete', 'Origen', 'Destino', 'Precio', 'Motivo de salida', 'Contraparte', 'Referencia', 'Notas'],
            fn (AnimalMovement $movement): array => [
                $this->date($movement->movement_date), AnimalMovement::TYPES[$movement->movement_type] ?? $movement->movement_type,
                $movement->animal_ear_tag, $movement->from_farm_name ?? $movement->from_location,
                $movement->to_farm_name ?? $movement->to_location, $movement->amount,
                AnimalMovement::EXIT_REASONS[$movement->exit_reason] ?? $movement->exit_reason,
                $movement->counterparty_name, $movement->reference, $movement->notes,
            ],
        );
    }

    private function financeSheet(): AccountDataSheet
    {
        $categories = array_merge(...array_values(FinancialTransaction::CATEGORIES));

        return new AccountDataSheet(
            'Finanzas',
            $this->withAnimal($this->unscoped(FinancialTransaction::query())
                ->where(fn (Builder $query) => $query
                    ->whereIn('farm_id', $this->farmIds())
                    ->orWhereIn('animal_id', $this->animalIds())))
                ->with(['farm' => fn ($query) => $this->unscoped($query)->withTrashed()])
                ->orderBy('transaction_date')->orderBy('id'),
            ['Fecha', 'Tipo', 'Categoría', 'Concepto', 'Monto', 'Finca', 'Arete', 'Medio de pago', 'Referencia', 'Notas'],
            fn (FinancialTransaction $transaction): array => [
                $this->date($transaction->transaction_date), FinancialTransaction::TYPES[$transaction->type] ?? $transaction->type,
                $categories[$transaction->category] ?? $transaction->category, $transaction->title, $transaction->amount,
                $transaction->farm?->name, $transaction->animal?->ear_tag,
                FinancialTransaction::PAYMENT_METHODS[$transaction->payment_method] ?? $transaction->payment_method,
                $transaction->reference, $transaction->notes,
            ],
        );
    }

    private function valuationsSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Valoraciones',
            $this->withAnimal($this->unscoped(AnimalValuation::query())->whereIn('animal_id', $this->animalIds()))->orderBy('valuation_date')->orderBy('id'),
            ['Fecha', 'Arete', 'Animal', 'Valor estimado', 'Notas'],
            fn (AnimalValuation $valuation): array => [
                $this->date($valuation->valuation_date), $valuation->animal?->ear_tag, $valuation->animal?->name,
                $valuation->amount, $valuation->notes,
            ],
        );
    }

    private function remindersSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Recordatorios',
            $this->withAnimal($this->unscoped(CalendarReminder::query())->whereIn('farm_id', $this->farmIds()))
                ->with(['farm' => fn ($query) => $this->unscoped($query)->withTrashed()])
                ->orderBy('event_date')->orderBy('id'),
            ['Fecha', 'Título', 'Descripción', 'Finca', 'Arete'],
            fn (CalendarReminder $reminder): array => [
                $this->date($reminder->event_date), $reminder->title, $reminder->description,
                $reminder->farm?->name, $reminder->animal?->ear_tag,
            ],
        );
    }

    private function usersSheet(): AccountDataSheet
    {
        return new AccountDataSheet(
            'Usuarios',
            User::query()->where('tenant_id', $this->tenant->getKey())->with('roles')->orderBy('id'),
            ['Nombre', 'Correo', 'Rol', 'Estado', 'Forma de entrar', 'Primer ingreso', 'Términos aceptados el', 'Versión aceptada'],
            fn (User $user): array => [
                $user->name, $user->email, $user->roles->pluck('name')->map(fn (string $role): string => ucfirst($role))->implode(', '),
                ['active' => 'Activo', 'inactive' => 'Inactivo', 'pending' => 'Invitación pendiente'][$user->account_status] ?? $user->account_status,
                ['google' => 'Google', 'password' => 'Correo y contraseña'][$user->auth_method] ?? $user->auth_method,
                $user->first_login_at?->format('Y-m-d H:i'), $user->terms_accepted_at?->format('Y-m-d H:i'), $user->terms_version,
            ],
        );
    }

    /**
     * Quita el filtro de fincas del usuario que descarga: el alcance lo da la cuenta.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>|\Illuminate\Database\Eloquent\Relations\Relation<TModel, *, *>  $query
     * @return Builder<TModel>|\Illuminate\Database\Eloquent\Relations\Relation<TModel, *, *>
     */
    private function unscoped(mixed $query): mixed
    {
        return $query->withoutGlobalScope(FarmAccessScope::class);
    }

    private function withAnimal(Builder $query): Builder
    {
        return $query->with(['animal' => fn ($animalQuery) => $this->unscoped($animalQuery)->withTrashed()]);
    }

    private function farmIds(): QueryBuilder
    {
        return Farm::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->getKey())->select('id')->toBase();
    }

    private function animalIds(): QueryBuilder
    {
        return Animal::query()->withoutGlobalScopes()->whereIn('farm_id', $this->farmIds())->select('id')->toBase();
    }

    private function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->format('Y-m-d') : ($value ?: null);
    }

    private function yesNo(bool $value): string
    {
        return $value ? 'Sí' : 'No';
    }
}
