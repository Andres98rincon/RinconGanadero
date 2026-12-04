<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LoginLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'StrongPassword123';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'operator@hatosoft.test',
            'password' => self::PASSWORD,
        ]);
        $this->logOutTestUser();
    }

    public function test_five_failed_attempts_lock_the_account_for_five_minutes_even_with_the_right_password(): void
    {
        $this->failLogin($this->user->email, 4)->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos. Te queda 1 intento antes del bloqueo temporal.']);

        $this->failLogin($this->user->email)
            ->assertSessionHasErrors('email')
            ->assertSessionHas('login_lockout_seconds', 300);
        $this->assertStringContainsString('Alcanzaste el límite de intentos fallidos', session('errors')->first('email'));

        $this->login($this->user->email, self::PASSWORD)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get(route('login'))->assertSee('Inicio de sesión bloqueado temporalmente')->assertSee('data-login-locked', false);

        $this->travel(LoginLockout::LOCKOUT_SECONDS + 1)->seconds();

        $this->login($this->user->email, self::PASSWORD)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_a_successful_login_resets_the_failed_attempts_of_the_account(): void
    {
        $this->failLogin($this->user->email, 4);
        $this->login($this->user->email, self::PASSWORD)->assertRedirect(route('dashboard'));
        $this->logOutTestUser();

        $this->failLogin($this->user->email, 4)->assertSessionMissing('login_lockout_seconds');

        $this->login($this->user->email, self::PASSWORD)->assertRedirect(route('dashboard'));
    }

    public function test_repeated_failures_from_one_ip_across_accounts_lock_that_ip(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->failLogin("intruder{$attempt}@hatosoft.test");
        }

        $this->login($this->user->email, self::PASSWORD)
            ->assertSessionHasErrors('email')
            ->assertSessionHas('login_lockout_seconds');
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post(route('login'), ['email' => $this->user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('dashboard'));
    }

    public function test_failed_attempts_lockouts_and_blocked_attempts_are_logged(): void
    {
        $this->failLogin($this->user->email, 5);
        $this->login($this->user->email, self::PASSWORD);

        $this->assertSame(5, Activity::query()->where('event', 'password_login_rejected')->count());
        $lockout = Activity::query()->where('event', 'login_lockout')->sole();
        $this->assertSame('account', $lockout->getExtraProperty('scope'));
        $this->assertSame($this->user->email, $lockout->getExtraProperty('email'));
        $this->assertSame('127.0.0.1', $lockout->getExtraProperty('ip'));
        $this->assertSame(1, Activity::query()->where('event', 'login_blocked')->count());
    }

    private function failLogin(string $email, int $times = 1): TestResponse
    {
        $response = null;

        foreach (range(1, $times) as $attempt) {
            $response = $this->login($email, 'WrongPassword123');
        }

        return $response;
    }

    private function login(string $email, string $password): TestResponse
    {
        return $this->from(route('login'))->post(route('login'), ['email' => $email, 'password' => $password]);
    }
}
