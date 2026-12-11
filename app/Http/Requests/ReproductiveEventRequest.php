<?php

namespace App\Http\Requests;

use App\Models\Animal;
use App\Models\ReproductiveEvent;
use App\Rules\UniqueEarTagInAccount;
use App\Services\ReproductiveAgePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReproductiveEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Descarta las filas de terneros nuevos que quedaron vacías (por ejemplo, al vincular una cría existente).
     */
    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('calves'))) {
            return;
        }

        $this->merge([
            'calves' => array_values(array_filter(
                $this->input('calves'),
                fn (mixed $calf): bool => is_array($calf) && collect($calf)->filter(fn (mixed $value): bool => filled($value))->isNotEmpty(),
            )),
        ]);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'animal_id' => [
                'required',
                'integer',
                Rule::exists('animals', 'id')->where(fn ($query) => $query
                    ->where('species', 'bovine')
                    ->where('sex', 'female')
                    ->where('status', 'active')
                    ->whereNull('deleted_at')),
            ],
            'event_type' => ['required', Rule::in(array_keys(ReproductiveEvent::TYPES))],
            'event_date' => ['required', 'date', 'before_or_equal:today'],
            'sire_animal_id' => [
                'exclude_unless:event_type,natural_mating,artificial_insemination,calving',
                'nullable',
                'integer',
                Rule::exists('animals', 'id')->where(fn ($query) => $query
                    ->where('species', 'bovine')
                    ->where('sex', 'male')
                    ->where('status', 'active')
                    ->whereNull('deleted_at')),
            ],
            'sire_name' => [
                'exclude_unless:event_type,natural_mating,artificial_insemination,calving',
                'nullable',
                'string',
                'max:150',
            ],
            'semen_code' => [
                'exclude_unless:event_type,artificial_insemination',
                'nullable',
                'string',
                'max:100',
            ],
            'technician' => [
                'exclude_unless:event_type,artificial_insemination',
                'nullable',
                'string',
                'max:150',
            ],
            'diagnosis_result' => [
                'exclude_unless:event_type,pregnancy_diagnosis',
                'required',
                Rule::in(['pregnant', 'not_pregnant']),
            ],
            'expected_calving_date' => [
                'exclude_unless:event_type,pregnancy_diagnosis',
                'nullable',
                'date',
                'after:event_date',
                'required_if:diagnosis_result,pregnant',
            ],
            'gestation_weeks' => [
                'exclude_unless:event_type,abortion',
                'nullable',
                'integer',
                'between:1,45',
            ],
            'calving_difficulty' => [
                'exclude_unless:event_type,calving',
                'required',
                Rule::in(['normal', 'assisted', 'cesarean']),
            ],
            'calves' => [
                'exclude_unless:event_type,calving',
                'nullable',
                'array',
                'max:10',
            ],
            'existing_calf_ids' => [
                'exclude_unless:event_type,calving',
                'nullable',
                'array',
                'max:10',
            ],
            'existing_calf_ids.*' => [
                'exclude_unless:event_type,calving',
                'integer',
                'distinct',
                'different:animal_id',
                Rule::exists('animals', 'id')->where(fn ($query) => $query
                    ->where('species', 'bovine')
                    ->where('status', 'active')
                    ->whereNull('deleted_at')),
                Rule::unique('reproductive_event_calves', 'animal_id'),
            ],
            'calves.*.ear_tag' => [
                'exclude_unless:event_type,calving',
                'required',
                'string',
                'max:40',
                'distinct',
                new UniqueEarTagInAccount(UniqueEarTagInAccount::tenantFor(
                    $this->user()->tenant_id,
                    Animal::query()->withoutGlobalScopes()->whereKey($this->integer('animal_id'))->value('farm_id'),
                )),
            ],
            'calves.*.name' => ['exclude_unless:event_type,calving', 'nullable', 'string', 'max:100'],
            'calves.*.sex' => ['exclude_unless:event_type,calving', 'required', Rule::in(['female', 'male'])],
            'calves.*.birth_weight_kg' => ['exclude_unless:event_type,calving', 'nullable', 'numeric', 'min:0', 'max:99999.99'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['animal_id', 'event_type', 'event_date'])) {
                    return;
                }

                $cow = Animal::query()->find($this->integer('animal_id'));
                $ageViolation = $cow ? app(ReproductiveAgePolicy::class)->violation($cow, (string) $this->input('event_type'), (string) $this->input('event_date')) : null;

                if ($ageViolation !== null) {
                    $validator->errors()->add('event_date', $ageViolation);
                }

                if ($this->input('event_type') !== 'calving') {
                    return;
                }

                $existingCalfIds = array_filter((array) $this->input('existing_calf_ids', []));

                if ($existingCalfIds === [] && count((array) $this->input('calves', [])) === 0) {
                    $validator->errors()->add('calves', 'Registra al menos un ternero nuevo o vincula una cría ya registrada.');
                }

                if ($validator->errors()->has('existing_calf_ids.*')) {
                    return;
                }

                $eventDate = Carbon::parse((string) $this->input('event_date'));

                Animal::query()->whereKey($existingCalfIds)->get(['id', 'ear_tag', 'birth_date', 'dam_id'])->each(function (Animal $calf) use ($validator, $eventDate): void {
                    if ($calf->dam_id !== null && $calf->dam_id !== $this->integer('animal_id')) {
                        $validator->errors()->add('existing_calf_ids', "La cría {$calf->ear_tag} ya tiene registrada otra madre.");
                    }

                    if ($calf->birth_date !== null && abs($calf->birth_date->diffInDays($eventDate)) > 15) {
                        $validator->errors()->add('existing_calf_ids', "La fecha de nacimiento de {$calf->ear_tag} ({$calf->birth_date->format('d/m/Y')}) no coincide con la fecha del parto.");
                    }
                });
            },
            function (Validator $validator): void {
                if (! in_array($this->input('event_type'), ['natural_mating', 'artificial_insemination'], true)) {
                    return;
                }

                if ($this->filled('sire_animal_id') || $this->filled('sire_name')) {
                    return;
                }

                $validator->errors()->add('sire_animal_id', 'Registra el toro o el nombre del semental utilizado.');
            },
        ];
    }

    public function messages(): array
    {
        return [
            'animal_id.exists' => 'Selecciona una vaca bovina activa.',
            'sire_animal_id.exists' => 'El semental debe ser un bovino macho activo.',
            'event_date.before_or_equal' => 'La fecha del evento no puede ser futura.',
            'expected_calving_date.required_if' => 'Indica la fecha probable de parto para confirmar la preñez.',
            'expected_calving_date.after' => 'La fecha probable de parto debe ser posterior al evento.',
            'calves.*.ear_tag.unique' => 'La identificación del ternero ya está registrada.',
            'calves.*.ear_tag.distinct' => 'Cada ternero debe tener una identificación diferente.',
            'existing_calf_ids.*.exists' => 'La cría seleccionada debe ser un bovino activo.',
            'existing_calf_ids.*.unique' => 'La cría seleccionada ya está vinculada a otro parto.',
            'existing_calf_ids.*.different' => 'La vaca no puede ser su propia cría.',
        ];
    }
}
