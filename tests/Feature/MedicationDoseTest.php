<?php

namespace Tests\Feature;

use App\Models\Animal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicationDoseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dose_follows_the_weight_of_the_animal(): void
    {
        $this->get(route('medications.dose', ['medication' => 'ivermectin_1', 'weight_kg' => 450]))
            ->assertOk()
            ->assertSee('9 <small>ml</small>', false)
            ->assertSee('36,0 @')
            ->assertSee('35 días');
    }

    public function test_a_large_volume_is_split_between_application_sites(): void
    {
        $this->get(route('medications.dose', ['medication' => 'oxytetracycline_la_20', 'weight_kg' => 300]))
            ->assertOk()
            ->assertSee('30 <small>ml</small>', false)
            ->assertSee('3 sitios de 10 ml');
    }

    public function test_ivermectin_is_blocked_for_a_cow_in_milk_and_uses_her_recorded_weight(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'status' => 'active', 'current_weight_kg' => 500, 'reproductive_status' => 'open']);
        $cow->productionRecords()->create(['record_date' => today()->subDays(2)->toDateString(), 'morning_liters' => 8]);

        $this->get(route('medications.dose', ['medication' => 'ivermectin_1', 'animal_id' => $cow->id]))
            ->assertOk()
            ->assertSee('10 <small>ml</small>', false)
            ->assertSee('no se debe usar en vacas lactando')
            ->assertDontSee('Registrar aplicación en la bitácora');
    }

    public function test_a_milk_withdrawal_product_warns_to_discard_the_milk(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'status' => 'active', 'current_weight_kg' => 400, 'reproductive_status' => 'lactating']);

        $this->get(route('medications.dose', ['medication' => 'flunixin_5', 'animal_id' => $cow->id]))
            ->assertOk()
            ->assertSee('17,6 <small>ml</small>', false)
            ->assertSee('descarte la leche durante 36 horas')
            ->assertSee('Registrar aplicación en la bitácora');
    }

    public function test_a_custom_product_uses_the_label_concentration_and_dose(): void
    {
        $this->get(route('medications.dose', ['medication' => 'custom', 'weight_kg' => 200, 'concentration_mg_ml' => 50, 'dose_mg_kg' => 2.5, 'custom_name' => 'Producto X']))
            ->assertOk()
            ->assertSee('10 <small>ml</small>', false)
            ->assertSee('Producto X');

        $this->get(route('medications.dose', ['medication' => 'custom', 'weight_kg' => 200]))
            ->assertSessionHasErrors(['concentration_mg_ml', 'dose_mg_kg']);
    }

    public function test_fixed_dose_products_depend_on_the_animal_size_not_the_exact_weight(): void
    {
        $this->get(route('medications.dose', ['medication' => 'compleland_b12', 'weight_kg' => 420]))
            ->assertOk()
            ->assertSee('5 a 8 <small>ml</small>', false)
            ->assertSee('Dosis fija por animal (adulto)');

        $this->get(route('medications.dose', ['medication' => 'compleland_b12', 'weight_kg' => 90]))
            ->assertOk()
            ->assertSee('2 a 4 <small>ml</small>', false);

        $this->get(route('medications.dose', ['medication' => 'oxytocin_10', 'weight_kg' => 500]))
            ->assertOk()
            ->assertSee('1 a 2 <small>ml</small>', false)
            ->assertSee('cuello del útero cerrado');
    }

    public function test_injectable_calcium_is_dosed_in_milliliters_per_kilogram(): void
    {
        $this->get(route('medications.dose', ['medication' => 'calcium_borogluconate', 'weight_kg' => 500]))
            ->assertOk()
            ->assertSee('250 <small>ml</small>', false)
            ->assertSee('500 kg × 0,5 ml/kg = 250 ml')
            ->assertSee('Zoocalcin');
    }

    public function test_a_sold_animal_cannot_be_used_for_a_dose(): void
    {
        $animal = Animal::factory()->create(['status' => 'sold', 'farm_id' => null]);

        $this->get(route('medications.dose', ['medication' => 'ivermectin_1', 'animal_id' => $animal->id]))
            ->assertSessionHasErrors('animal_id');
    }
}
