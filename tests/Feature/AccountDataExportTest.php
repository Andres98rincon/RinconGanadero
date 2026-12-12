<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\FinancialTransaction;
use App\Models\MilkProductionRecord;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountDataExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_administrator_downloads_every_record_of_the_account_and_nothing_from_other_accounts(): void
    {
        $this->freezeSecond();
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ['name' => 'Ganadería El Roble']);
        $assignedFarm = $administrator->farms()->firstOrFail();
        $unassignedFarm = Farm::factory()->create(['tenant_id' => $administrator->tenant_id, 'name' => 'Finca sin asignar']);
        $cow = Animal::factory()->create(['farm_id' => $assignedFarm->id, 'ear_tag' => 'ROB-001']);
        $archivedCow = Animal::factory()->create(['farm_id' => $unassignedFarm->id, 'ear_tag' => 'ROB-002']);
        $archivedCow->delete();
        MilkProductionRecord::factory()->create(['animal_id' => $cow->id, 'record_date' => '2026-12-01', 'morning_liters' => 8, 'evening_liters' => 6.5]);
        FinancialTransaction::factory()->create(['farm_id' => $assignedFarm->id, 'title' => 'Venta de leche diciembre']);

        $otherAccountFarm = Farm::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'name' => 'Finca ajena']);
        Animal::factory()->create(['farm_id' => $otherAccountFarm->id, 'ear_tag' => 'AJENA-001']);
        FinancialTransaction::factory()->create(['farm_id' => $otherAccountFarm->id, 'title' => 'Gasto ajeno']);

        $response = $this->actingAs($administrator)->get(route('profile.data-export'));

        $response->assertOk()->assertDownload('mis-datos-ganaderia-el-roble-'.now()->format('Y-m-d').'.xlsx');
        $workbook = $this->workbook($response);

        $this->assertSame(
            ['Resumen', 'Fincas', 'Potreros', 'Animales', 'Sanidad y pesajes', 'Reproducción', 'Producción de leche', 'Compras, ventas y traslados', 'Finanzas', 'Valoraciones', 'Recordatorios', 'Usuarios'],
            $workbook->getSheetNames(),
        );
        $this->assertEqualsCanonicalizing([$assignedFarm->name, 'Finca sin asignar'], $this->column($workbook, 'Fincas', 'B'));
        $this->assertEqualsCanonicalizing(['ROB-001', 'ROB-002'], $this->column($workbook, 'Animales', 'A'));
        $this->assertSame(['No', 'Sí'], $this->column($workbook, 'Animales', 'AC'));
        $this->assertSame([14.5], $this->column($workbook, 'Producción de leche', 'F'));
        $this->assertSame(['Venta de leche diciembre'], $this->column($workbook, 'Finanzas', 'D'));
        $this->assertSame([$administrator->email], $this->column($workbook, 'Usuarios', 'B'));
        $this->assertDatabaseHas('activity_log', ['causer_id' => $administrator->id, 'event' => 'data_exported']);
    }

    public function test_suspended_account_can_still_download_its_data(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ['status' => 'suspended']);

        $this->actingAs($administrator)->get(route('profile.data-export'))->assertOk();
    }

    public function test_operator_cannot_download_the_account_data(): void
    {
        $operator = $this->accountMember(AccessControl::OPERATOR_ROLE);

        $this->actingAs($operator)->get(route('profile.data-export'))->assertForbidden();
        $this->actingAs($operator)->get(route('profile.edit'))->assertOk()->assertDontSee(route('profile.data-export'));
    }

    public function test_platform_owner_without_an_account_has_nothing_to_download(): void
    {
        $this->get(route('profile.data-export'))->assertNotFound();
    }

    public function test_guest_is_sent_to_sign_in(): void
    {
        $this->logOutTestUser();

        $this->get(route('profile.data-export'))->assertRedirect(route('login'));
    }

    /**
     * @param  array<string, mixed>  $tenantAttributes
     */
    private function accountMember(string $role, array $tenantAttributes = []): User
    {
        $tenant = Tenant::factory()->create($tenantAttributes);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName($role, 'web'));
        $user->farms()->attach(Farm::factory()->create(['tenant_id' => $tenant->id]));

        return $user;
    }

    private function workbook(TestResponse $response): Spreadsheet
    {
        return IOFactory::load($response->baseResponse->getFile()->getPathname());
    }

    /**
     * @return array<int, mixed>
     */
    private function column(Spreadsheet $workbook, string $sheet, string $column): array
    {
        $worksheet = $workbook->getSheetByNameOrThrow($sheet);
        $values = [];

        for ($row = 2; $row <= $worksheet->getHighestDataRow(); $row++) {
            $values[] = $worksheet->getCell($column.$row)->getValue();
        }

        return $values;
    }
}
