<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Coupon;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\VerifyAccountEmail;
use App\Services\Billing\ModuleDemos;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_module_outside_the_plan_redirects_to_the_locked_page(): void
    {
        $this->actingAs($this->tenantAdmin('gratis'));

        $this->get(route('finance.index'))->assertRedirect(route('billing.locked', ['module' => 'finance']));
        $this->get(route('billing.locked', ['module' => 'finance']))->assertOk()->assertSee('Finanzas y costos');
    }

    public function test_module_granted_to_one_account_opens_even_if_its_plan_lacks_it(): void
    {
        $admin = $this->tenantAdmin('gratis');
        $admin->tenant->syncModuleOverrides(['finance' => true]);

        $this->actingAs($admin)->get(route('finance.index'))->assertOk();
    }

    public function test_paid_plan_keeps_its_modules_during_grace_days(): void
    {
        $admin = $this->tenantAdmin('profesional', ['current_period_ends_at' => now()->subDays(2), 'grace_days' => 5]);

        $this->actingAs($admin)->get(route('finance.index'))->assertOk();
        $this->assertSame('grace', $admin->tenant->subscriptionState());
    }

    public function test_overdue_account_after_grace_days_can_read_everything_but_change_nothing(): void
    {
        $admin = $this->tenantAdmin('profesional', ['current_period_ends_at' => now()->subDays(10), 'grace_days' => 5]);
        $farm = $admin->tenant->farms()->firstOrFail();

        $this->actingAs($admin);
        $this->assertSame('read_only', $admin->tenant->subscriptionState());
        $this->get(route('finance.index'))->assertOk()->assertSee('solo lectura');
        $this->from(route('farms.edit', $farm))
            ->put(route('farms.update', $farm), ['code' => $farm->code, 'name' => 'Nombre nuevo', 'status' => 'active'])
            ->assertRedirect(route('farms.edit', $farm))
            ->assertSessionHas('error');
        $this->postJson(route('farms.store'), ['code' => 'EXTRA-01', 'name' => 'Finca extra', 'status' => 'active'])->assertForbidden();
        $this->get(route('billing.index'))->assertOk()->assertSee('solo lectura');

        $this->assertNotSame('Nombre nuevo', $farm->fresh()->name);
        $this->assertSame(1, $admin->tenant->farms()->count());
    }

    public function test_paid_plan_falls_back_to_the_free_plan_after_the_read_only_days_without_losing_data(): void
    {
        $admin = $this->tenantAdmin('profesional', ['current_period_ends_at' => now()->subDays(5 + Tenant::READ_ONLY_DAYS + 1), 'grace_days' => 5]);

        $this->actingAs($admin)->get(route('finance.index'))->assertRedirect(route('billing.locked', ['module' => 'finance']));
        $this->assertSame('expired', $admin->tenant->subscriptionState());
        $this->assertSame('gratis', $admin->tenant->effectivePlan()->slug);
        $this->assertSame(1, $admin->tenant->farms()->count());
    }

    public function test_plan_limit_blocks_creating_one_more_farm(): void
    {
        $admin = $this->tenantAdmin('gratis');

        $this->actingAs($admin)
            ->from(route('farms.create'))
            ->post(route('farms.store'), ['code' => 'EXTRA-01', 'name' => 'Finca extra', 'status' => 'active'])
            ->assertRedirect(route('farms.create'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('farms', ['code' => 'EXTRA-01']);
    }

    public function test_suspended_account_is_confined_to_its_plan_page(): void
    {
        $admin = $this->tenantAdmin('profesional', ['status' => 'suspended']);
        $this->actingAs($admin);

        $this->get(route('dashboard'))->assertRedirect(route('billing.index'));
        $this->get(route('billing.index'))->assertOk();
    }

    public function test_signup_creates_the_account_its_administrator_and_first_farm(): void
    {
        $this->logOutTestUser();
        Notification::fake();

        $this->post(route('signup.store'), [
            'account_name' => 'Ganadería La Esperanza',
            'farm_name' => 'La Esperanza',
            'municipality' => 'Montería',
            'name' => 'Laura Gómez',
            'email' => 'Laura@Example.test',
            'phone' => '3001234567',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
            'terms' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'laura@example.test')->firstOrFail();
        $tenant = $user->tenant;
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole(AccessControl::ADMIN_ROLE));
        $this->assertSame('Ganadería La Esperanza', $tenant->name);
        $this->assertSame('gratis', $tenant->plan->slug);
        $this->assertSame('free', $tenant->subscriptionState());
        $this->assertSame(['La Esperanza'], $tenant->farms()->pluck('name')->all());
        $this->assertTrue($user->farms()->whereKey($tenant->farms()->value('id'))->exists());
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(config('legal.version'), $user->terms_version);
        $this->assertSame('127.0.0.1', $user->terms_accepted_ip);
        Notification::assertSentTo($user, VerifyAccountEmail::class);
    }

    public function test_signup_starts_a_trial_when_the_registration_plan_has_trial_days(): void
    {
        $this->logOutTestUser();
        $this->freezeSecond();
        Plan::query()->update(['is_default' => false]);
        Plan::query()->where('slug', 'profesional')->update(['is_default' => true, 'trial_days' => 14]);

        $this->post(route('signup.store'), [
            'account_name' => 'Hato Prueba',
            'farm_name' => 'El Prado',
            'name' => 'Pedro Ruiz',
            'email' => 'pedro@example.test',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
            'terms' => '1',
        ])->assertRedirect(route('verification.notice'));

        $tenant = User::query()->where('email', 'pedro@example.test')->firstOrFail()->tenant;
        $this->assertSame('trial', $tenant->subscriptionState());
        $this->assertSame(now()->addDays(14)->toDateTimeString(), $tenant->trial_ends_at->toDateTimeString());
    }

    public function test_upgrading_mid_period_discounts_the_unused_days_already_paid(): void
    {
        $this->freezeSecond();
        $admin = $this->tenantAdmin('profesional', ['current_period_ends_at' => now()->addDays(15)]);
        SubscriptionPayment::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'plan_id' => $admin->tenant->plan_id,
            'amount' => 40000,
            'months' => 1,
            'status' => 'approved',
            'period_ends_at' => now()->addDays(15),
        ]);
        $hacienda = Plan::query()->where('slug', 'hacienda')->firstOrFail();
        $this->actingAs($admin);

        $this->postJson(route('billing.quote'), ['plan_id' => $hacienda->id, 'billing_cycle' => 'monthly'])
            ->assertOk()
            ->assertJson(['base' => 99900, 'credit' => 20000, 'amount' => 79900]);
        $this->postJson(route('billing.quote'), ['plan_id' => $admin->tenant->plan_id, 'billing_cycle' => 'monthly'])
            ->assertOk()
            ->assertJson(['credit' => 0, 'amount' => 49900]);
    }

    public function test_locked_module_offers_to_upgrade_to_a_plan_that_includes_it(): void
    {
        $admin = $this->tenantAdmin('gratis');
        $profesional = Plan::query()->where('slug', 'profesional')->firstOrFail();

        $this->actingAs($admin)->get(route('billing.locked', ['module' => 'finance']))
            ->assertOk()
            ->assertSee('Mejorar a Profesional')
            ->assertSee(route('billing.index', ['plan' => $profesional->id]), false);
        $this->get(route('billing.index', ['plan' => $profesional->id]))
            ->assertOk()
            ->assertSee('<option value="'.$profesional->id.'" selected', false);
    }

    public function test_locked_module_plays_its_demo_video_when_one_is_published(): void
    {
        $video = public_path('videos/modulos/reports.mp4');
        file_put_contents($video, '');
        $this->beforeApplicationDestroyed(fn () => @unlink($video));

        $this->actingAs($this->tenantAdmin('gratis'))->get(route('billing.locked', ['module' => 'reports']))
            ->assertOk()
            ->assertSee('<video src="'.asset('videos/modulos/reports.mp4').'"', false);
        $this->get(route('billing.locked', ['module' => 'finance']))->assertOk()->assertDontSee('<video', false);
    }

    public function test_locked_module_shows_its_animated_demo_and_others_keep_the_preview(): void
    {
        $this->actingAs($this->tenantAdmin('gratis'));

        foreach (array_keys(ModuleDemos::DEMOS) as $module) {
            $this->get(route('billing.locked', ['module' => $module]))
                ->assertOk()
                ->assertSee('data-ig-player', false)
                ->assertSeeInOrder(array_column(ModuleDemos::DEMOS[$module]['steps'], 'title'));
        }

        $this->get(route('billing.locked', ['module' => 'weather']))->assertOk()->assertDontSee('data-ig-player', false)->assertSee('lock-preview', false);
    }

    public function test_quote_applies_a_valid_coupon_and_explains_an_expired_one(): void
    {
        $admin = $this->tenantAdmin('gratis');
        $plan = Plan::query()->where('slug', 'profesional')->firstOrFail();
        Coupon::factory()->create(['code' => 'LANZAMIENTO', 'discount_type' => 'percent', 'discount_value' => 20]);
        Coupon::factory()->create(['code' => 'VIEJO', 'ends_at' => now()->subDay()]);
        $this->actingAs($admin);

        $this->postJson(route('billing.quote'), ['plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'coupon_code' => 'lanzamiento'])
            ->assertOk()
            ->assertJson(['base' => 49900, 'discount' => 9980, 'amount' => 39920, 'coupon_error' => null]);

        $expired = $this->postJson(route('billing.quote'), ['plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'coupon_code' => 'VIEJO'])
            ->assertOk()
            ->assertJson(['amount' => 49900]);
        $this->assertNotNull($expired->json('coupon_error'));
    }

    public function test_reported_payment_is_priced_on_the_server_and_notifies_the_platform_owner(): void
    {
        Storage::fake('local');
        $owner = $this->platformOwner();
        $admin = $this->tenantAdmin('gratis');
        $plan = Plan::query()->where('slug', 'profesional')->firstOrFail();
        $coupon = Coupon::factory()->create(['code' => 'DESC10', 'discount_type' => 'fixed', 'discount_value' => 10000]);
        $this->actingAs($admin);

        $this->post(route('billing.payments.store'), [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'coupon_code' => 'DESC10',
            'method' => 'nequi',
            'reference' => 'M123456',
            'paid_on' => now()->toDateString(),
            'amount' => 1,
            'proof' => UploadedFile::fake()->createWithContent('pago.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
        ])->assertRedirect(route('billing.index'));

        $payment = SubscriptionPayment::query()->sole();
        $this->assertSame('pending', $payment->status);
        $this->assertEquals(39900, (float) $payment->amount);
        $this->assertSame($coupon->id, $payment->coupon_id);
        $this->assertTrue($payment->hasMedia('proof'));
        $this->assertSame(1, $owner->notifications()->count());

        $this->post(route('billing.payments.store'), [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'method' => 'nequi',
            'reference' => 'M999',
            'paid_on' => now()->toDateString(),
            'proof' => UploadedFile::fake()->create('otro.pdf', 50, 'application/pdf'),
        ])->assertSessionHas('error');
        $this->assertSame(1, SubscriptionPayment::query()->count());
    }

    public function test_client_cannot_open_another_accounts_farm_invoice_proof_or_ticket(): void
    {
        $admin = $this->tenantAdmin('profesional');
        $otherAdmin = $this->tenantAdmin('profesional');
        $otherTenant = $otherAdmin->tenant;
        $otherFarm = $otherTenant->farms()->firstOrFail();
        $payment = SubscriptionPayment::factory()->create(['tenant_id' => $otherTenant->id, 'status' => 'approved', 'invoice_number' => 'FS-000001']);
        $ticket = SupportTicket::query()->create(['tenant_id' => $otherTenant->id, 'user_id' => $otherAdmin->id, 'type' => 'queja', 'priority' => 'normal', 'subject' => 'Privado']);
        $this->actingAs($admin);

        $this->get(route('farms.show', $otherFarm))->assertNotFound();
        $this->get(route('billing.invoices.show', $payment))->assertNotFound();
        $this->get(route('billing.payments.proof', $payment))->assertNotFound();
        $this->get(route('support.show', $ticket))->assertNotFound();
    }

    public function test_client_sees_its_own_invoice(): void
    {
        $admin = $this->tenantAdmin('profesional');
        $payment = SubscriptionPayment::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'plan_id' => $admin->tenant->plan_id,
            'status' => 'approved',
            'invoice_number' => 'FS-000007',
            'reviewed_at' => now(),
            'period_starts_at' => now(),
            'period_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($admin)->get(route('billing.invoices.show', $payment))
            ->assertOk()
            ->assertSee('FS-000007')
            ->assertSee($admin->tenant->name);
    }

    private function tenantAdmin(string $planSlug, array $tenantAttributes = []): User
    {
        $tenant = Tenant::factory()->create([
            'plan_id' => Plan::query()->where('slug', $planSlug)->value('id'),
            ...$tenantAttributes,
        ]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $farm = Farm::factory()->create(['tenant_id' => $tenant->id]);
        $user->farms()->attach($farm);

        return $user;
    }

    private function platformOwner(): User
    {
        $owner = User::factory()->create();
        $owner->assignRole(Role::findByName(AccessControl::SUPER_ADMIN_ROLE, 'web'));

        return $owner;
    }
}
