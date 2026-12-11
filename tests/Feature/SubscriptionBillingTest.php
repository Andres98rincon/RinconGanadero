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

    public function test_paid_plan_falls_back_to_the_free_plan_after_grace_days_without_losing_data(): void
    {
        $admin = $this->tenantAdmin('profesional', ['current_period_ends_at' => now()->subDays(10), 'grace_days' => 5]);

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
