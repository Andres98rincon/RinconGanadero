<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_activates_two_factor_scanning_the_qr_and_confirming_a_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('profile.two-factor.store'))->assertRedirect(route('profile.edit').'#dos-pasos');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Por confirmar')->assertSee('<svg', false);

        $this->post(route('profile.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('two_factor_code');
        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());

        $secret = decrypt($user->fresh()->two_factor_secret);
        $this->post(route('profile.two-factor.confirm'), ['code' => $this->currentCode($secret)])->assertSessionHas('show_recovery_codes');

        $user->refresh();
        $this->assertTrue($user->hasEnabledTwoFactorAuthentication());
        $this->get(route('profile.edit'))->assertSee('Activa')->assertSee('Tus códigos de respaldo')->assertSee($user->recoveryCodes()[0]);
        $this->get(route('profile.edit'))->assertDontSee('Tus códigos de respaldo');
    }

    public function test_password_login_asks_for_the_code_before_opening_the_session(): void
    {
        $this->logOutTestUser();
        $user = $this->userWithTwoFactor(['email' => 'dueno@hatosoft.test', 'password' => 'ClaveSegura2026']);

        $this->post(route('login.store'), ['email' => 'dueno@hatosoft.test', 'password' => 'ClaveSegura2026'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->get(route('two-factor.login'))->assertOk()->assertSee('Escribe el código de tu celular');

        $this->post(route('two-factor.login.store'), ['code' => '123456'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => $this->currentCode()])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, Activity::query()->where('event', 'password_login')->count());
    }

    public function test_recovery_code_opens_the_session_once(): void
    {
        $this->logOutTestUser();
        $this->userWithTwoFactor(['email' => 'dueno@hatosoft.test', 'password' => 'ClaveSegura2026']);

        $this->post(route('login.store'), ['email' => 'dueno@hatosoft.test', 'password' => 'ClaveSegura2026']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'respaldo-uno'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        auth()->guard('web')->logout();
        $this->post(route('login.store'), ['email' => 'dueno@hatosoft.test', 'password' => 'ClaveSegura2026']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'respaldo-uno']);
        $this->assertGuest();
    }

    public function test_login_without_two_factor_still_works_and_wrong_passwords_keep_the_lockout_warning(): void
    {
        $this->logOutTestUser();
        $user = User::factory()->create(['email' => 'simple@hatosoft.test', 'password' => 'ClaveSegura2026']);

        foreach (range(1, 3) as $attempt) {
            $this->post(route('login.store'), ['email' => 'simple@hatosoft.test', 'password' => 'Equivocada'])->assertSessionHasErrors('email');
        }
        $this->assertSame(3, Activity::query()->where('event', 'password_login_rejected')->count());

        $this->post(route('login.store'), ['email' => 'simple@hatosoft.test', 'password' => 'ClaveSegura2026'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_login_also_asks_for_the_code(): void
    {
        $this->logOutTestUser();
        $user = $this->userWithTwoFactor(['email' => 'google@hatosoft.test', 'password' => null, 'auth_method' => 'google']);
        $user->forceFill(['google_id' => 'google-sub-2fa'])->save();
        Socialite::fake('google', GoogleUser::fake(['id' => 'google-sub-2fa', 'email' => 'google@hatosoft.test', 'email_verified' => true]));

        $this->get(route('google.callback'))->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => $this->currentCode()])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_turning_off_two_factor_requires_a_valid_code(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)->delete(route('profile.two-factor.destroy'), ['code' => '000000'])->assertSessionHasErrors('two_factor_code');
        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());

        $this->delete(route('profile.two-factor.destroy'), ['code' => 'respaldo-dos'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)->post(route('profile.two-factor.recovery-codes'), ['code' => $this->currentCode()])->assertSessionHas('show_recovery_codes');

        $codes = $user->fresh()->recoveryCodes();
        $this->assertCount(8, $codes);
        $this->assertNotContains('respaldo-uno', $codes);
        $this->get(route('profile.edit'))->assertSee($codes[0]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function userWithTwoFactor(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill([
            'two_factor_secret' => encrypt(self::SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode(['respaldo-uno', 'respaldo-dos'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    private function currentCode(string $secret = self::SECRET): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }
}
