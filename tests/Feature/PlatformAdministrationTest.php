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
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlatformAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->owner = auth()->user();
    }

    public function test_client_users_cannot_open_the_platform_panel(): void
    {
        $this->actingAs($this->tenantAdmin('hacienda'));

        $this->get(route('platform.index'))->assertForbidden();
        $this->get(route('platform.payments.index'))->assertForbidden();
    }

    public function test_every_platform_page_renders_for_the_owner(): void
    {
        $client = $this->tenantAdmin('profesional', ['name' => 'Hato El Roble', 'current_period_ends_at' => now()->addDays(4)]);
        $payment = SubscriptionPayment::factory()->create(['tenant_id' => $client->tenant_id, 'plan_id' => $client->tenant->plan_id]);
        $ticket = SupportTicket::query()->create(['tenant_id' => $client->tenant_id, 'user_id' => $client->id, 'type' => 'peticion', 'priority' => 'alta', 'subject' => 'Ayuda con pesajes']);
        $ticket->addMessage($client, 'No encuentro el botón', fromStaff: false);
        $coupon = Coupon::factory()->create();
        $plan = Plan::query()->where('slug', 'profesional')->firstOrFail();

        $this->get(route('platform.index'))->assertOk()->assertSee('Hato El Roble')->assertSee('Por vencer');
        $this->get(route('platform.tenants.show', $client->tenant))->assertOk()->assertSee($client->tenant->farms()->value('name'));
        $this->get(route('platform.tenants.create'))->assertOk();
        $this->get(route('platform.payments.index'))->assertOk()->assertSee($payment->reference);
        $this->get(route('platform.support.index'))->assertOk()->assertSee('Ayuda con pesajes');
        $this->get(route('platform.support.show', $ticket))->assertOk()->assertSee('No encuentro el botón');
        $this->get(route('platform.plans.index'))->assertOk();
        $this->get(route('platform.plans.edit', $plan))->assertOk();
        $this->get(route('platform.coupons.index'))->assertOk()->assertSee($coupon->code);
        $this->get(route('platform.reports.index'))->assertOk();
        $this->get(route('platform.settings.edit'))->assertOk();
        $this->get(route('platform.announcements.create'))->assertOk();
    }

    public function test_approving_a_payment_activates_the_plan_numbers_the_invoice_and_counts_the_coupon(): void
    {
        $this->freezeSecond();
        $client = $this->tenantAdmin('gratis');
        $plan = Plan::query()->where('slug', 'profesional')->firstOrFail();
        $coupon = Coupon::factory()->create();
        $payment = SubscriptionPayment::factory()->create([
            'tenant_id' => $client->tenant_id,
            'plan_id' => $plan->id,
            'coupon_id' => $coupon->id,
            'billing_cycle' => 'yearly',
            'months' => 12,
            'submitted_by' => $client->id,
        ]);

        $this->post(route('platform.payments.approve', $payment))->assertSessionHas('success');

        $tenant = $client->tenant->fresh();
        $payment->refresh();
        $this->assertSame('approved', $payment->status);
        $this->assertSame('FS-000001', $payment->invoice_number);
        $this->assertSame($plan->id, $tenant->plan_id);
        $this->assertSame('active', $tenant->subscriptionState());
        $this->assertSame(now()->addMonthsNoOverflow(12)->toDateTimeString(), $tenant->current_period_ends_at->toDateTimeString());
        $this->assertSame(1, $coupon->fresh()->redemptions_count);
        $this->assertSame(1, $client->notifications()->count());
        $this->post(route('platform.payments.approve', $payment))->assertSessionHas('error');
    }

    public function test_renewing_an_active_plan_adds_the_months_after_the_current_end(): void
    {
        $this->freezeSecond();
        $client = $this->tenantAdmin('profesional', ['current_period_ends_at' => now()->addDays(10)]);
        $first = SubscriptionPayment::factory()->create(['tenant_id' => $client->tenant_id, 'plan_id' => $client->tenant->plan_id, 'status' => 'approved', 'invoice_number' => 'FS-000004']);
        $renewal = SubscriptionPayment::factory()->create(['tenant_id' => $client->tenant_id, 'plan_id' => $client->tenant->plan_id]);

        $this->post(route('platform.payments.approve', $renewal));

        $this->assertSame(now()->addDays(10)->addMonthNoOverflow()->toDateTimeString(), $client->tenant->fresh()->current_period_ends_at->toDateTimeString());
        $this->assertSame('FS-000005', $renewal->fresh()->invoice_number);
        $this->assertSame('FS-000004', $first->fresh()->invoice_number);
    }

    public function test_rejecting_a_payment_requires_a_reason_and_leaves_the_plan_unchanged(): void
    {
        $client = $this->tenantAdmin('gratis');
        $payment = SubscriptionPayment::factory()->create(['tenant_id' => $client->tenant_id, 'plan_id' => Plan::query()->where('slug', 'hacienda')->value('id'), 'submitted_by' => $client->id]);

        $this->post(route('platform.payments.reject', $payment), ['review_notes' => ''])->assertSessionHasErrors('review_notes');
        $this->post(route('platform.payments.reject', $payment), ['review_notes' => 'La referencia no aparece en Nequi'])->assertSessionHas('success');

        $this->assertSame('rejected', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->invoice_number);
        $this->assertSame('gratis', $client->tenant->fresh()->plan->slug);
        $this->assertSame('La referencia no aparece en Nequi', $client->notifications()->sole()->data['body']);
    }

    public function test_owner_creates_a_client_account_with_trial_days(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $plan = Plan::query()->where('slug', 'profesional')->firstOrFail();

        $this->post(route('platform.tenants.store'), [
            'account_name' => 'Agropecuaria Los Pinos',
            'farm_name' => 'Los Pinos',
            'name' => 'Marta Díaz',
            'email' => 'marta@example.test',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
            'plan_id' => $plan->id,
            'trial_days' => 20,
        ])->assertSessionHasNoErrors();

        $tenant = Tenant::query()->where('name', 'Agropecuaria Los Pinos')->sole();
        $admin = $tenant->users()->sole();
        $this->assertSame('trial', $tenant->subscriptionState());
        $this->assertSame(now()->addDays(20)->toDateTimeString(), $tenant->trial_ends_at->toDateTimeString());
        $this->assertTrue($admin->hasRole(AccessControl::ADMIN_ROLE));
        $this->assertSame(1, $tenant->farms()->count());
        Notification::assertSentTo($admin, VerifyAccountEmail::class);
    }

    public function test_owner_suspends_reactivates_and_grants_trial_days(): void
    {
        $this->freezeSecond();
        $client = $this->tenantAdmin('gratis');
        $tenant = $client->tenant;
        $hacienda = Plan::query()->where('slug', 'hacienda')->firstOrFail();

        $this->post(route('platform.tenants.action', $tenant), ['action' => 'suspend']);
        $this->assertSame('suspended', $tenant->fresh()->subscriptionState());

        $this->post(route('platform.tenants.action', $tenant), ['action' => 'activate']);
        $this->assertSame('free', $tenant->fresh()->subscriptionState());

        $this->post(route('platform.tenants.action', $tenant), ['action' => 'trial', 'days' => 15, 'plan_id' => $hacienda->id]);
        $tenant->refresh();
        $this->assertSame('trial', $tenant->subscriptionState());
        $this->assertSame($hacienda->id, $tenant->plan_id);
        $this->assertSame(now()->addDays(15)->toDateTimeString(), $tenant->trial_ends_at->toDateTimeString());
        $this->assertTrue($tenant->hasModule('finance'));
    }

    public function test_owner_changes_plan_price_and_modules(): void
    {
        $plan = Plan::query()->where('slug', 'gratis')->firstOrFail();

        $this->put(route('platform.plans.update', $plan), [
            'name' => 'Gratis',
            'is_free' => '1',
            'is_active' => '1',
            'is_default' => '1',
            'trial_days' => 0,
            'max_farms' => 1,
            'max_animals' => 80,
            'max_users' => 2,
            'sort_order' => 1,
            'modules' => ['weights', 'finance'],
        ])->assertSessionHasNoErrors();

        $plan->refresh();
        $this->assertSame(80, $plan->max_animals);
        $this->assertTrue($plan->includesModule('finance'));
        $this->assertFalse($plan->includesModule('calendar'));
    }

    public function test_support_ticket_reaches_the_owner_and_the_reply_reaches_the_client(): void
    {
        $client = $this->tenantAdmin('gratis');

        $this->actingAs($client)->post(route('support.store'), [
            'type' => 'reclamo',
            'priority' => 'alta',
            'subject' => 'Me cobraron dos veces',
            'body' => 'Pagué el lunes y otra vez el martes.',
        ]);
        $ticket = SupportTicket::query()->sole();
        $this->assertSame('open', $ticket->status);
        $this->assertSame(1, $this->owner->notifications()->count());

        $this->actingAs($this->owner)->post(route('platform.support.reply', $ticket), ['body' => 'Ya devolvimos el segundo pago.']);

        $this->assertSame('answered', $ticket->fresh()->status);
        $notification = $client->notifications()->sole();
        $this->assertSame(route('support.show', $ticket), $notification->data['url']);
        $this->actingAs($client)->get(route('support.show', $ticket))->assertOk()->assertSee('Ya devolvimos el segundo pago.');
    }

    public function test_announcement_reaches_only_the_chosen_plan_users(): void
    {
        $professional = $this->tenantAdmin('profesional');
        $free = $this->tenantAdmin('gratis');

        $this->post(route('platform.announcements.store'), [
            'audience' => 'plan',
            'plan_id' => $professional->tenant->plan_id,
            'recipients' => 'all',
            'title' => 'Nuevo módulo de potreros',
            'body' => 'Ya puedes planear la rotación.',
        ])->assertSessionHas('success');

        $this->assertSame('Nuevo módulo de potreros', $professional->notifications()->sole()->data['title']);
        $this->assertSame(0, $free->notifications()->count());
        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_invoice_export_neutralizes_spreadsheet_formulas(): void
    {
        $client = $this->tenantAdmin('profesional', ['name' => '=HYPERLINK("http://example.test")']);
        SubscriptionPayment::factory()->create([
            'tenant_id' => $client->tenant_id,
            'plan_id' => $client->tenant->plan_id,
            'status' => 'approved',
            'reviewed_at' => now(),
            'invoice_number' => 'FS-000001',
        ]);

        $csv = $this->get(route('platform.reports.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(';=HYPERLINK', $csv);
    }

    private function tenantAdmin(string $planSlug, array $tenantAttributes = []): User
    {
        $tenant = Tenant::factory()->create([
            'plan_id' => Plan::query()->where('slug', $planSlug)->value('id'),
            ...$tenantAttributes,
        ]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $user->farms()->attach(Farm::factory()->create(['tenant_id' => $tenant->id]));

        return $user;
    }
}
