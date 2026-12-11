<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\MilkProductionRecord;
use App\Models\Paddock;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VoiceCommandTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private Paddock $paddock;

    private Animal $lucera;

    private Animal $canela;

    private Animal $tornado;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
        $this->farm = Farm::factory()->create();
        $this->paddock = Paddock::factory()->create(['farm_id' => $this->farm->id, 'name' => 'Lote 2', 'code' => 'POT-0002']);
        $this->lucera = $this->animal(['ear_tag' => 'HT-0214', 'name' => 'Lucera', 'sex' => 'female', 'reproductive_status' => 'pregnant', 'current_weight_kg' => 400]);
        $this->canela = $this->animal(['ear_tag' => '305', 'name' => 'Canela', 'sex' => 'female', 'reproductive_status' => 'open']);
        $this->tornado = $this->animal(['ear_tag' => '512', 'name' => 'Tornado', 'sex' => 'male']);
    }

    public function test_voice_page_opens(): void
    {
        $this->get(route('voice.index'))->assertOk()->assertSee('Registro por voz')->assertSee('data-voice-app', false);
    }

    public function test_calving_is_understood_and_saved_through_the_reproduction_form(): void
    {
        $proposal = $this->interpret('Lucera parió una hembra ayer, chapeta 515, le pusimos de nombre Estrella')
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('intent', 'calving')
            ->assertJsonPath('animal.id', $this->lucera->id)
            ->json();

        $this->assertSame('HT-0214 · Lucera parió una hembra ayer.', $proposal['summary']);
        $payload = $this->payload($proposal);
        $this->assertSame(['2026-12-09', 'female', '515', 'Estrella', 'normal'], [$payload['event_date'], $payload['calves'][0]['sex'], $payload['calves'][0]['ear_tag'], $payload['calves'][0]['name'], $payload['calving_difficulty']]);

        $this->post($proposal['action'], $payload, ['Accept' => 'application/json'])->assertRedirect();

        $calf = Animal::query()->where('ear_tag', '515')->firstOrFail();
        $this->assertSame(['female', 'Estrella', $this->lucera->id, '2026-12-09'], [$calf->sex, $calf->name, $calf->dam_id, $calf->birth_date->toDateString()]);
    }

    public function test_calving_without_the_calf_tag_is_rejected_by_the_real_validation(): void
    {
        $proposal = $this->interpret('la 214 parió gemelos, parto asistido')->assertJsonPath('intent', 'calving')->json();
        $payload = $this->payload($proposal);

        $this->assertSame('assisted', $payload['calving_difficulty']);
        $this->assertCount(2, $payload['calves'] ?? [null, null]);
        $this->postJson($proposal['action'], [...$payload, 'calves' => [['sex' => 'female'], ['sex' => 'male']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['calves.0.ear_tag', 'calves.1.ear_tag']);
        $this->assertSame(3, Animal::query()->count());
    }

    public function test_male_or_unknown_animal_asks_to_choose_the_cow(): void
    {
        $this->interpret('Tornado parió una hembra')
            ->assertJsonPath('status', 'needs_animal')
            ->assertJsonPath('animal', null)
            ->assertJsonFragment(['message' => '512 · Tornado está registrado como macho; este registro es solo para hembras. Elige la vaca correcta.']);

        $options = collect($this->interpret('la vaca parió un macho')->assertJsonPath('status', 'needs_animal')->json('animal_options'))->pluck('value')->all();
        $this->assertEqualsCanonicalizing([$this->lucera->id, $this->canela->id], $options);
    }

    public function test_spoken_weight_is_saved_through_the_weights_form(): void
    {
        $proposal = $this->interpret('pesé la 214, cuatrocientos doce kilos')
            ->assertJsonPath('intent', 'weighing')
            ->assertJsonPath('animal.id', $this->lucera->id)
            ->json();

        $this->assertEquals(412, $this->payload($proposal)['weight_kg']);
        $this->post($proposal['action'], $this->payload($proposal))->assertRedirect();
        $this->assertEquals(412, $this->lucera->fresh()->current_weight_kg);
    }

    public function test_weight_far_from_the_last_one_is_warned(): void
    {
        $this->interpret('Lucera pesa 41 kilos')->assertJsonFragment(['warnings' => ['Revisa el peso: su último registro fue 400 kg y ahora serían 41 kg.']]);
    }

    public function test_milk_by_milking_is_saved_and_a_repeated_day_is_warned_and_rejected(): void
    {
        $proposal = $this->interpret('Canela dio doce y medio litros en la mañana y 8 en la tarde')->assertJsonPath('intent', 'milk')->json();
        $payload = $this->payload($proposal);

        $this->assertEquals([12.5, 8], [$payload['morning_liters'], $payload['evening_liters']]);
        $this->post($proposal['action'], $payload)->assertRedirect();
        $this->assertEquals(20.5, MilkProductionRecord::query()->where('animal_id', $this->canela->id)->firstOrFail()->total_liters);

        $again = $this->interpret('Canela dio 10 litros')->json();
        $this->assertContains('305 · Canela ya tiene leche registrada el 10/12/2026. Para cambiarla, edita ese registro en Producción de leche.', $again['warnings']);
        $this->postJson($again['action'], $this->payload($again))->assertUnprocessable();
    }

    public function test_insemination_and_pregnancy_diagnosis_are_understood(): void
    {
        $service = $this->interpret('inseminé a Canela con el toro Tornado el lunes, pajilla 1234')->assertJsonPath('intent', 'artificial_insemination')->json();
        $servicePayload = $this->payload($service);
        $this->assertSame(['2026-12-07', $this->tornado->id, '1234'], [$servicePayload['event_date'], (int) $servicePayload['sire_animal_id'], $servicePayload['semen_code']]);
        $this->post($service['action'], $servicePayload)->assertRedirect();

        $diagnosis = $this->interpret('palpé a la 305, preñada de 3 meses')->assertJsonPath('intent', 'pregnancy_diagnosis')->json();
        $diagnosisPayload = $this->payload($diagnosis);
        $this->assertSame(['pregnant', '2027-06-20'], [$diagnosisPayload['diagnosis_result'], $diagnosisPayload['expected_calving_date']]);
        $this->post($diagnosis['action'], $diagnosisPayload)->assertRedirect();
        $this->assertSame('pregnant', $this->canela->fresh()->reproductive_status);
    }

    public function test_natural_mating_without_a_sire_is_rejected_by_the_real_validation(): void
    {
        $proposal = $this->interpret('a Canela la montaron hoy')->assertJsonPath('intent', 'natural_mating')->json();

        $this->assertContains('Falta el toro o el semen usado: dilo («con el toro Tornado») o escríbelo abajo.', $proposal['warnings']);
        $this->postJson($proposal['action'], $this->payload($proposal))->assertUnprocessable();
    }

    public function test_vaccine_goes_to_the_animal_log_with_its_booster_date_and_cost(): void
    {
        $proposal = $this->interpret('vacuné a la 214 contra aftosa, costó 20 mil pesos, refuerzo en 6 meses')->assertJsonPath('intent', 'vaccination')->json();
        $payload = $this->payload($proposal);

        $this->assertSame(['Vacuna contra aftosa', '2027-06-10'], [$payload['title'], $payload['due_date']]);
        $this->assertEquals(20000, $payload['cost']);
        $this->assertSame(route('animals.events.store', $this->lucera), $proposal['action']);
        $this->post($proposal['action'], $payload)->assertRedirect(route('animals.show', $this->lucera));
        $this->assertDatabaseHas('animal_events', ['animal_id' => $this->lucera->id, 'event_type' => 'vaccination', 'title' => 'Vacuna contra aftosa']);
    }

    public function test_spoken_dates_are_never_in_the_future(): void
    {
        $this->assertSame('2026-12-07', $this->payload($this->interpret('Canela está en celo hace 3 días')->json())['event_date']);
        $this->assertSame('2026-12-08', $this->payload($this->interpret('Canela está en celo antier')->json())['event_date']);
        $this->assertSame('2025-12-25', $this->payload($this->interpret('Canela entró en celo el 25 de diciembre')->json())['event_date']);
    }

    public function test_unknown_phrase_returns_examples(): void
    {
        $this->interpret('hola cómo estás')->assertJsonPath('status', 'unknown')->assertJsonStructure(['examples']);
    }

    public function test_module_outside_the_plan_is_reported_before_recording(): void
    {
        $tenant = Tenant::factory()->create(['plan_id' => Plan::query()->where('slug', 'gratis')->value('id')]);
        $tenant->syncModuleOverrides(['voice' => true]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $this->farm->forceFill(['tenant_id' => $tenant->id])->save();
        $user->farms()->attach($this->farm);

        $this->actingAs($user);
        $this->interpret('Lucera parió una hembra')->assertJsonPath('status', 'locked')->assertJsonPath('upgrade_url', route('billing.locked', ['module' => 'reproduction']));
        $this->interpret('pesé la 214, 410 kilos')->assertJsonPath('status', 'ok');
    }

    public function test_lot_weighing_lists_the_paddock_animals_and_saves_each_weight(): void
    {
        $this->interpret('pesé el lote 2, promedio 410 kilos')
            ->assertJsonPath('intent', 'lot_weighing')
            ->assertJsonPath('paddock.id', $this->paddock->id)
            ->assertJsonPath('average', 410)
            ->assertJsonCount(3, 'animals');

        $animalIds = [$this->lucera->id, $this->canela->id, $this->tornado->id];
        $this->postJson(route('voice.lot.entry'), ['text' => '214, cuatrocientos doce', 'animal_ids' => $animalIds])
            ->assertExactJson(['animal_id' => $this->lucera->id, 'weight' => 412]);
        $this->postJson(route('voice.lot.entry'), ['text' => 'Canela trescientos ochenta kilos', 'animal_ids' => $animalIds])
            ->assertExactJson(['animal_id' => $this->canela->id, 'weight' => 380]);

        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [
            ['animal_id' => $this->lucera->id, 'weight_kg' => 412],
            ['animal_id' => $this->canela->id, 'weight_kg' => 380],
        ]])->assertOk()->assertJsonPath('message', 'Guardamos 2 pesajes.');

        $this->assertEquals([412, 380], [$this->lucera->fresh()->current_weight_kg, $this->canela->fresh()->current_weight_kg]);
        $this->assertSame([1, 1, 0], [
            $this->lucera->events()->where('event_type', 'weighing')->count(),
            $this->canela->events()->where('event_type', 'weighing')->count(),
            $this->tornado->events()->where('event_type', 'weighing')->count(),
        ]);
    }

    public function test_lot_weighing_saves_nothing_when_one_row_is_invalid(): void
    {
        $stranger = Animal::factory()->create(['farm_id' => Farm::factory()->create()->id]);
        $administrator = User::factory()->create();
        $administrator->assignRole('administrador');
        $administrator->farms()->attach($this->farm);
        $young = $this->animal(['birth_date' => '2026-12-05']);

        $this->actingAs($administrator);
        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [
            ['animal_id' => $this->lucera->id, 'weight_kg' => 412],
            ['animal_id' => $stranger->id, 'weight_kg' => 300],
        ]])->assertUnprocessable()->assertJsonValidationErrors('rows.1.animal_id');

        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-01', 'rows' => [
            ['animal_id' => $this->lucera->id, 'weight_kg' => 412],
            ['animal_id' => $young->id, 'weight_kg' => 30],
        ]])->assertUnprocessable()->assertJsonValidationErrors('rows.1.animal_id');

        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-11', 'rows' => [['animal_id' => $this->lucera->id, 'weight_kg' => 412]]])
            ->assertUnprocessable()->assertJsonValidationErrors('event_date');

        $this->assertSame(0, $this->lucera->events()->where('event_type', 'weighing')->count());
    }

    private function interpret(string $text): TestResponse
    {
        return $this->postJson(route('voice.interpret'), ['text' => $text])->assertOk();
    }

    /**
     * Arma lo que enviaría la tarjeta de confirmación: los campos con valor, con nombres de formulario.
     *
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    private function payload(array $proposal): array
    {
        $query = collect($proposal['fields'])
            ->filter(fn (array $field): bool => ($field['value'] ?? null) !== null && $field['value'] !== '')
            ->map(fn (array $field): string => urlencode($field['name']).'='.urlencode((string) $field['value']))
            ->implode('&');
        parse_str($query, $payload);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function animal(array $attributes): Animal
    {
        return Animal::factory()->create([
            'farm_id' => $this->farm->id,
            'paddock_id' => $this->paddock->id,
            'species' => 'bovine',
            'status' => 'active',
            'birth_date' => '2021-01-01',
            ...$attributes,
        ]);
    }
}
