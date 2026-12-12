<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->logOutTestUser();
        Notification::fake();
    }

    public function test_new_rancher_finishes_the_signup_with_google_and_enters_without_confirming_the_email(): void
    {
        $this->returnFromGoogle('google-sub-new', 'Ana@Example.test', 'Ana Torres')->assertRedirect(route('signup.google'));
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);

        $this->get(route('signup.google'))->assertOk()->assertSee('ana@example.test')->assertSee('value="Ana Torres"', false);
        $this->post(route('signup.google.store'), $this->signupData())->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'ana@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('google', $user->auth_method);
        $this->assertSame('google-sub-new', $user->google_id);
        $this->assertSame(config('legal.version'), $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertNull($user->password);
        $this->assertSame('Ganadería El Roble', $user->tenant->name);
        $this->assertSame(['El Roble'], $user->tenant->farms()->pluck('name')->all());
        Notification::assertNothingSent();
        $this->get(route('dashboard'))->assertOk();

        auth()->guard('web')->logout();
        $this->returnFromGoogle('google-sub-new', 'ana@example.test', 'Ana Torres')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_signup_requires_the_terms_and_the_ranch_details(): void
    {
        $this->returnFromGoogle('google-sub-new', 'ana@example.test', 'Ana Torres');

        $this->post(route('signup.google.store'), $this->signupData(['terms' => '', 'farm_name' => '']))
            ->assertSessionHasErrors(['terms', 'farm_name']);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);
    }

    public function test_google_signup_expires_and_cannot_be_reached_without_google(): void
    {
        $this->get(route('signup.google'))->assertRedirect(route('login'));
        $this->post(route('signup.google.store'), $this->signupData())->assertRedirect(route('login'));

        $this->returnFromGoogle('google-sub-new', 'ana@example.test', 'Ana Torres');
        $this->travel(16)->minutes();

        $this->post(route('signup.google.store'), $this->signupData())->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);
    }

    public function test_email_registered_while_finishing_the_signup_is_not_duplicated(): void
    {
        $this->returnFromGoogle('google-sub-new', 'ana@example.test', 'Ana Torres');
        User::factory()->create(['email' => 'ana@example.test']);

        $this->post(route('signup.google.store'), $this->signupData())->assertRedirect(route('login'))->assertSessionHas('error');

        $this->assertGuest();
        $this->assertSame(1, User::query()->where('email', 'ana@example.test')->count());
    }

    private function returnFromGoogle(string $googleId, string $email, string $name): TestResponse
    {
        Socialite::fake('google', GoogleUser::fake([
            'id' => $googleId,
            'email' => $email,
            'name' => $name,
            'email_verified' => true,
        ]));

        return $this->get(route('google.callback'));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function signupData(array $overrides = []): array
    {
        return [
            'name' => 'Ana Torres',
            'account_name' => 'Ganadería El Roble',
            'farm_name' => 'El Roble',
            'terms' => '1',
            ...$overrides,
        ];
    }
}
