<?php

namespace App\Http\Requests;

use App\Models\CattlePrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCattlePricesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'zone' => ['required', Rule::in(array_keys(CattlePrice::ZONES))],
            'recorded_on' => ['required', 'date', 'before_or_equal:today'],
            'source' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
            'prices' => ['required', 'array:'.implode(',', array_keys(CattlePrice::CATEGORIES))],
            'prices.*' => ['array:price_per_kg,price_per_head'],
            'prices.*.price_per_kg' => ['nullable', 'numeric', 'min:100', 'max:1000000'],
            'prices.*.price_per_head' => ['nullable', 'numeric', 'min:10000', 'max:1000000000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasAnyPrice = collect($this->input('prices', []))
                    ->contains(fn (mixed $row): bool => is_array($row) && (filled($row['price_per_kg'] ?? null) || filled($row['price_per_head'] ?? null)));

                if (! $hasAnyPrice) {
                    $validator->errors()->add('prices', 'Escriba al menos un precio por kilo o por cabeza.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'zone' => 'zona',
            'recorded_on' => 'fecha',
            'source' => 'fuente',
            'prices.*.price_per_kg' => 'precio por kilo',
            'prices.*.price_per_head' => 'precio por cabeza',
        ];
    }
}
