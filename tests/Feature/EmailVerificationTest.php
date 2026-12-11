<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_with_unverified_email_is_sent_to_the_confirmation_page(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Confirma tu correo')->assertSee($user->email);
    }

    public function test_link_from_the_email_confirms_the_address_and_opens_the_platform(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('dashboard', ['verified' => 1]));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_for_a_different_address_does_not_confirm_the_email(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->getKey(),
            'hash' => sha1('otro@example.test'),
        ]);

        $this->actingAs($user)->get($url)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_signup_rejects_temporary_email_providers(): void
    {
        $this->logOutTestUser();

        $this->post(route('signup.store'), $this->signupData(['email' => 'robot@Mailinator.com']))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'robot@mailinator.com']);
    }

    public function test_signup_rejects_bots_that_fill_the_hidden_field(): void
    {
        $this->logOutTestUser();

        $this->post(route('signup.store'), $this->signupData(['website' => 'https://spam.example']))
            ->assertSessionHasErrors('website');

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);
    }

    public function test_prune_removes_public_signups_that_never_confirmed_their_email(): void
    {
        $user = $this->signUp('basura@example.test');
        $tenant = $user->tenant;

        $this->travel(8)->days();
        $this->artisan('accounts:prune-unverified')->assertSuccessful();

        $this->assertModelMissing($user);
        $this->assertSoftDeleted($tenant);
        $this->assertSame(0, $tenant->farms()->withoutGlobalScopes()->whereNull('deleted_at')->count());
    }

    public function test_prune_keeps_recent_confirmed_or_used_accounts(): void
    {
        $recent = $this->signUp('reciente@example.test');
        $confirmed = $this->signUp('confirmada@example.test');
        $confirmed->markEmailAsVerified();
        $withAnimals = $this->signUp('animales@example.test');
        Animal::factory()->create(['farm_id' => $withAnimals->tenant->farms()->withoutGlobalScopes()->value('id')]);
        $withPayment = $this->signUp('pago@example.test');
        SubscriptionPayment::factory()->create(['tenant_id' => $withPayment->tenant_id]);

        $this->travel(8)->days();
        $recent->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->artisan('accounts:prune-unverified')->assertSuccessful();

        foreach ([$recent, $confirmed, $withAnimals, $withPayment] as $user) {
            $this->assertModelExists($user);
            $this->assertNotSoftDeleted(Tenant::class, ['id' => $user->tenant_id]);
        }
    }

    private function signUp(string $email): User
    {
        $this->logOutTestUser();
        Notification::fake();

        $this->post(route('signup.store'), $this->signupData(['email' => $email]))->assertSessionHasNoErrors();
        $this->logOutTestUser();

        return User::query()->where('email', $email)->firstOrFail();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function signupData(array $overrides = []): array
    {
        return [
            'account_name' => 'Ganadería El Roble',
            'farm_name' => 'El Roble',
            'name' => 'Ana Torres',
            'email' => 'ana@example.test',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
            'terms' => '1',
            ...$overrides,
        ];
    }
}
