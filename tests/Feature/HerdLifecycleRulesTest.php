<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\Paddock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HerdLifecycleRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_animal_without_a_farm_can_be_opened_in_the_sale_form_and_sold(): void
    {
        $animal = Animal::factory()->create(['farm_id' => null, 'paddock_id' => null, 'ear_tag' => 'SINFINCA-1', 'status' => 'active']);

        $this->get(route('animal-movements.create', ['animal_id' => $animal->id, 'movement_type' => 'sale']))
            ->assertOk()
            ->assertSessionHasNoErrors()
            ->assertSee('SINFINCA-1');

        $this->post(route('animal-movements.store'), [
            'movement_type' => 'sale',
            'movement_date' => today()->toDateString(),
            'animal_id' => $animal->id,
            'amount' => 2500,
            'exit_reason' => 'market',
        ])->assertSessionHasNoErrors();

        $this->assertSame('sold', $animal->fresh()->status);
    }

    public function test_a_sold_animal_rejects_new_field_events_and_hides_operations(): void
    {
        $animal = Animal::factory()->create(['status' => 'sold', 'farm_id' => null]);

        $this->post(route('animals.events.store', $animal), [
            'event_type' => 'vaccination',
            'event_date' => today()->toDateString(),
            'title' => 'Aftosa',
        ])->assertSessionHasErrors('event_type');

        $this->assertSame(0, $animal->events()->count());
        $this->get(route('animals.show', $animal))
            ->assertOk()
            ->assertSee('se conserva solo como historial')
            ->assertDontSee('Registrar pesaje')
            ->assertDontSee('Agregar a la bitacora');
    }

    public function test_the_inventory_lists_only_active_animals_unless_the_history_is_requested(): void
    {
        Animal::factory()->create(['ear_tag' => 'ACTIVO-1', 'status' => 'active']);
        Animal::factory()->create(['ear_tag' => 'VENDIDO-1', 'status' => 'sold', 'farm_id' => null]);

        $listed = fn (array $query): array => $this->get(route('animals.index', $query))->assertOk()->viewData('animals')->pluck('ear_tag')->sort()->values()->all();

        $this->assertSame(['ACTIVO-1'], $listed([]));
        $this->assertSame(['ACTIVO-1', 'VENDIDO-1'], $listed(['status' => 'all']));
        $this->assertSame(['VENDIDO-1'], $listed(['status' => 'sold']));
    }

    public function test_young_animals_show_their_age_with_days_in_the_inventory(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        Animal::factory()->create(['ear_tag' => 'RECIEN-1', 'status' => 'active', 'birth_date' => '2026-11-10']);
        Animal::factory()->create(['ear_tag' => 'CRIA-2M', 'status' => 'active', 'birth_date' => '2026-10-01']);
        Animal::factory()->create(['ear_tag' => 'ADULTA-1', 'status' => 'active', 'birth_date' => '2024-09-04']);

        $this->get(route('animals.index'))
            ->assertOk()
            ->assertSee('24 días')
            ->assertSee('2 meses y 3 días')
            ->assertSee('2 años y 3 meses')
            ->assertDontSee('0 meses');
    }

    public function test_the_animal_paddock_must_belong_to_the_selected_farm_and_sets_its_location(): void
    {
        $farm = Farm::factory()->create();
        $paddock = Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero La Ceiba']);
        $otherPaddock = Paddock::factory()->create();

        $this->post(route('animals.store'), $this->animalData(['farm_id' => $farm->id, 'paddock_id' => $otherPaddock->id]))
            ->assertSessionHasErrors('paddock_id');

        $this->post(route('animals.store'), $this->animalData(['farm_id' => $farm->id, 'paddock_id' => $paddock->id]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('animals', ['ear_tag' => 'CICLO-1', 'paddock_id' => $paddock->id, 'location' => 'Potrero La Ceiba']);

        $this->post(route('animals.store'), $this->animalData(['ear_tag' => 'CICLO-2', 'farm_id' => $farm->id]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('animals', ['ear_tag' => 'CICLO-2', 'farm_id' => $farm->id, 'paddock_id' => null]);
    }

    public function test_the_development_gallery_accepts_at_most_four_photos(): void
    {
        Storage::fake('public');
        $animal = Animal::factory()->create(['status' => 'active']);
        $photos = fn (int $count): array => array_map(fn (int $index) => UploadedFile::fake()->image("etapa-{$index}.jpg", 40, 40), range(1, $count));

        $this->put(route('animals.update', $animal), $this->animalData($this->currentAttributes($animal) + ['gallery_photos' => $photos(3), 'gallery_taken_on' => '2026-06-01']))
            ->assertSessionHasNoErrors();
        $this->assertCount(3, $animal->fresh()->getMedia('gallery'));
        $this->assertSame('2026-06-01', $animal->fresh()->getFirstMedia('gallery')->getCustomProperty('taken_on'));

        $this->put(route('animals.update', $animal), $this->animalData($this->currentAttributes($animal) + ['gallery_photos' => $photos(2)]))
            ->assertSessionHasErrors('gallery_photos');
        $this->assertCount(3, $animal->fresh()->getMedia('gallery'));

        $removedId = $animal->fresh()->getFirstMedia('gallery')->id;
        $this->put(route('animals.update', $animal), $this->animalData($this->currentAttributes($animal) + ['gallery_photos' => $photos(2), 'remove_gallery' => [$removedId]]))
            ->assertSessionHasNoErrors();
        $this->assertCount(4, $animal->fresh()->getMedia('gallery'));
        $this->assertNotContains($removedId, $animal->fresh()->getMedia('gallery')->pluck('id'));
    }

    public function test_the_catalog_shows_active_animals_with_their_development_photos(): void
    {
        Storage::fake('public');
        $animal = Animal::factory()->create(['name' => 'Lucera', 'status' => 'active']);
        $animal->addMedia(UploadedFile::fake()->image('principal.jpg', 40, 40))->toMediaCollection('photo');
        $animal->addMedia(UploadedFile::fake()->image('etapa.jpg', 40, 40))->withCustomProperties(['taken_on' => '2026-03-01'])->toMediaCollection('gallery');
        Animal::factory()->create(['name' => 'Vendida', 'status' => 'sold', 'farm_id' => null]);

        $this->get(route('animals.catalog'))
            ->assertOk()
            ->assertSee('Lucera')
            ->assertSee('Su desarrollo')
            ->assertDontSee('Vendida');
    }

    public function test_a_calving_can_link_an_already_registered_calf(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'birth_date' => today()->subYears(4)]);
        $calf = Animal::factory()->create(['ear_tag' => 'CRIA-1', 'sex' => 'male', 'birth_date' => null, 'dam_id' => null, 'acquisition_type' => 'unknown']);

        $this->post(route('reproduction.store'), [
            'animal_id' => $cow->id,
            'event_type' => 'calving',
            'event_date' => today()->subDays(2)->toDateString(),
            'calving_difficulty' => 'normal',
            'existing_calf_ids' => [$calf->id],
            'calves' => [['ear_tag' => '', 'name' => '', 'sex' => '', 'birth_weight_kg' => '']],
        ])->assertSessionHasNoErrors();

        $calf->refresh();
        $this->assertSame($cow->id, $calf->dam_id);
        $this->assertSame(today()->subDays(2)->toDateString(), $calf->birth_date->toDateString());
        $this->assertSame('born', $calf->acquisition_type);
        $this->assertTrue($cow->reproductiveEvents()->firstOrFail()->calves()->whereKey($calf->id)->exists());
        $this->assertSame(2, Animal::query()->count());
    }

    public function test_a_calving_without_new_or_linked_calves_is_rejected(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'birth_date' => today()->subYears(4)]);

        $this->post(route('reproduction.store'), [
            'animal_id' => $cow->id,
            'event_type' => 'calving',
            'event_date' => today()->toDateString(),
            'calving_difficulty' => 'normal',
        ])->assertSessionHasErrors('calves');
    }

    public function test_a_heifer_too_young_cannot_calve_or_be_milked(): void
    {
        $heifer = Animal::factory()->create(['sex' => 'female', 'birth_date' => today()->subMonths(10)]);

        $this->post(route('reproduction.store'), [
            'animal_id' => $heifer->id,
            'event_type' => 'calving',
            'event_date' => today()->toDateString(),
            'calving_difficulty' => 'normal',
            'calves' => [['ear_tag' => 'CRIA-JOVEN', 'sex' => 'female']],
        ])->assertSessionHasErrors('event_date');

        $this->post(route('animals.production.store', $heifer), [
            'record_date' => today()->toDateString(),
            'morning_liters' => 4,
        ])->assertSessionHasErrors('record_date');

        $this->assertSame(0, $heifer->reproductiveEvents()->count());
        $this->assertSame(0, $heifer->productionRecords()->count());
    }

    public function test_an_adult_cow_can_be_served_and_milked(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'birth_date' => today()->subMonths(30)]);

        $this->post(route('animals.production.store', $cow), [
            'record_date' => today()->toDateString(),
            'morning_liters' => 9,
        ])->assertSessionHasNoErrors();

        $this->post(route('reproduction.store'), [
            'animal_id' => $cow->id,
            'event_type' => 'natural_mating',
            'event_date' => today()->toDateString(),
            'sire_name' => 'Toro vecino',
        ])->assertSessionHasNoErrors();
    }

    public function test_the_farm_area_is_captured_in_square_meters_and_stored_in_hectares(): void
    {
        $this->post(route('farms.store'), [
            'code' => 'FIN-M2',
            'name' => 'La Medida',
            'status' => 'active',
            'area_m2' => '12345',
        ])->assertSessionHasNoErrors();

        $farm = Farm::query()->where('code', 'FIN-M2')->firstOrFail();
        $this->assertSame('1.2345', $farm->area_hectares);
        $this->assertSame(12345.0, $farm->area_square_meters);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function animalData(array $overrides = []): array
    {
        return array_merge([
            'ear_tag' => 'CICLO-1',
            'species' => 'bovine',
            'sex' => 'female',
            'identification_method' => 'visual',
            'status' => 'active',
            'acquisition_type' => 'born',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function currentAttributes(Animal $animal): array
    {
        return [
            'ear_tag' => $animal->ear_tag,
            'species' => $animal->species,
            'sex' => $animal->sex,
            'farm_id' => $animal->farm_id,
            'paddock_id' => $animal->paddock_id,
            'acquisition_type' => $animal->acquisition_type ?? 'born',
        ];
    }
}
