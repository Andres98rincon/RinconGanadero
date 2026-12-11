<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoverPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('public');
    }

    public function test_dashboard_no_longer_shows_the_platform_calf_caption(): void
    {
        $this->actingAs($this->tenantUser(AccessControl::ADMIN_ROLE))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Orgullo del hato')
            ->assertSee('Poner mi foto');
    }

    public function test_account_admin_can_upload_replace_and_remove_the_cover_photo(): void
    {
        $admin = $this->tenantUser(AccessControl::ADMIN_ROLE);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->put(route('cover-photo.update'), ['photo' => UploadedFile::fake()->image('finca.jpg', 1600, 900)])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->put(route('cover-photo.update'), ['photo' => UploadedFile::fake()->image('ganado.png', 1600, 900)]);

        $photos = $admin->tenant->fresh()->getMedia('cover-photo');
        $this->assertCount(1, $photos);
        $this->assertSame('ganado.png', $photos->first()->file_name);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertSee($admin->tenant->fresh()->coverPhotoUrl(), false)
            ->assertSee('Cambiar foto');

        $this->actingAs($admin)->delete(route('cover-photo.destroy'))->assertSessionHasNoErrors();

        $this->assertCount(0, $admin->tenant->fresh()->getMedia('cover-photo'));
    }

    public function test_cover_photo_belongs_to_one_account_only(): void
    {
        $admin = $this->tenantUser(AccessControl::ADMIN_ROLE);
        $otherAdmin = $this->tenantUser(AccessControl::ADMIN_ROLE);
        $admin->tenant->addMedia(UploadedFile::fake()->image('finca.jpg'))->toMediaCollection('cover-photo');

        $this->actingAs($otherAdmin)
            ->get(route('dashboard'))
            ->assertDontSee($admin->tenant->coverPhotoUrl(), false);
    }

    public function test_operator_cannot_change_the_cover_photo(): void
    {
        $operator = $this->tenantUser(AccessControl::OPERATOR_ROLE);

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertDontSee('Poner mi foto');

        $this->actingAs($operator)
            ->put(route('cover-photo.update'), ['photo' => UploadedFile::fake()->image('finca.jpg')])
            ->assertForbidden();
    }

    public function test_cover_photo_must_be_an_image(): void
    {
        $this->actingAs($this->tenantUser(AccessControl::ADMIN_ROLE))
            ->put(route('cover-photo.update'), ['photo' => UploadedFile::fake()->create('finca.pdf', 20, 'application/pdf')])
            ->assertSessionHasErrors(['photo' => 'El archivo seleccionado debe ser una imagen.']);
    }

    private function tenantUser(string $role): User
    {
        $tenant = Tenant::factory()->create(['plan_id' => Plan::query()->where('slug', 'profesional')->value('id')]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName($role, 'web'));
        $user->farms()->attach(Farm::factory()->create(['tenant_id' => $tenant->id]));

        return $user;
    }
}
