<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SubscriptionReminder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SubscriptionReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(now()->setTime(8, 0));
        Notification::fake();
    }

    public function test_account_admin_is_reminded_a_week_before_the_paid_period_ends(): void
    {
        $admin = $this->accountUser(['current_period_ends_at' => now()->addDays(7)->setTime(15, 0)]);
        $operator = $this->accountUser([], AccessControl::OPERATOR_ROLE, $admin->tenant);

        $this->artisan('billing:send-reminders')->assertSuccessful();

        Notification::assertSentTo($admin, SubscriptionReminder::class, fn (SubscriptionReminder $reminder): bool => $reminder->reason === 'renewal_due' && $reminder->days === 7);
        Notification::assertNotSentTo($operator, SubscriptionReminder::class);
    }

    public function test_trial_ending_tomorrow_gets_its_own_reminder(): void
    {
        $admin = $this->accountUser(['status' => 'trial', 'trial_ends_at' => now()->addDay()->setTime(6, 0)]);

        $this->artisan('billing:send-reminders')->assertSuccessful();

        Notification::assertSentTo($admin, SubscriptionReminder::class, fn (SubscriptionReminder $reminder): bool => $reminder->reason === 'trial_ending'
            && $reminder->title() === 'Tu prueba gratis termina mañana'
            && str_contains((string) $reminder->toMail($admin)->render(), route('billing.index')));
    }

    public function test_account_entering_grace_days_is_warned_only_once(): void
    {
        $admin = $this->accountUser(['current_period_ends_at' => now()->subHours(3)]);

        $this->artisan('billing:send-reminders')->assertSuccessful();
        $this->travel(1)->day();
        $this->artisan('billing:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($admin, SubscriptionReminder::class, 1);
    }

    public function test_account_switching_to_read_only_is_warned_once(): void
    {
        $admin = $this->accountUser(['current_period_ends_at' => now()->subDays(6), 'grace_days' => 5]);

        $this->artisan('billing:send-reminders')->assertSuccessful();
        $this->travel(1)->day();
        $this->artisan('billing:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($admin, SubscriptionReminder::class, 1);
        Notification::assertSentTo($admin, SubscriptionReminder::class, fn (SubscriptionReminder $reminder): bool => $reminder->reason === 'read_only_started'
            && str_contains($reminder->toArray($admin)['body'], 'solo lectura hasta el'));
    }

    public function test_accounts_without_a_due_date_today_are_not_reminded(): void
    {
        $this->accountUser(['current_period_ends_at' => now()->addDays(5)]);
        $this->accountUser(['current_period_ends_at' => now()->addDays(7), 'status' => 'suspended']);
        $this->accountUser(['current_period_ends_at' => now()->subDays(60)]);

        $this->artisan('billing:send-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $tenantAttributes
     */
    private function accountUser(array $tenantAttributes, string $role = AccessControl::ADMIN_ROLE, ?Tenant $tenant = null): User
    {
        $tenant ??= Tenant::factory()->create([
            'plan_id' => Plan::query()->where('slug', 'profesional')->value('id'),
            ...$tenantAttributes,
        ]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    }
}
