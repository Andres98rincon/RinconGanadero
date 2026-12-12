<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Farm;
use App\Models\User;
use App\Notifications\UserInvitation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->logOutTestUser();
        Notification::fake();
        $this->farm = Farm::factory()->create(['name' => 'La Esperanza']);
        $this->administrator = User::factory()->create(['name' => 'Rosa Dueña']);
        $this->administrator->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $this->administrator->farms()->attach($this->farm);
    }

    public function test_administrator_invites_by_email_and_the_person_creates_the_password(): void
    {
        $url = $this->invite('vaquero@hatosoft.test');

        $user = User::query()->where('email', 'vaquero@hatosoft.test')->firstOrFail();
        $this->assertSame('pending', $user->account_status);
        $this->assertNull($user->password);
        $this->assertTrue($user->hasPendingInvitation());

        auth()->guard('web')->logout();
        $this->get($url)->assertOk()->assertSee('Rosa Dueña')->assertSee('La Esperanza')->assertSee('vaquero@hatosoft.test');

        $this->post($url, ['password' => 'corta', 'password_confirmation' => 'corta', 'terms' => '1'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'ClaveSegura2026', 'password_confirmation' => 'ClaveSegura2026', 'terms' => '1'])->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('active', $user->account_status);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->hasPendingInvitation());
        $this->assertTrue($user->hasRole(AccessControl::OPERATOR_ROLE));
        $this->assertSame(config('legal.version'), $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);

        auth()->guard('web')->logout();
        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('error', 'Esta invitación ya fue aceptada. Inicia sesión con tu correo.');
    }

    public function test_tampered_expired_or_replaced_invitation_links_do_not_work(): void
    {
        $firstUrl = $this->invite('vaquero@hatosoft.test');
        $user = User::query()->where('email', 'vaquero@hatosoft.test')->firstOrFail();

        $this->travel(1)->minutes();
        $this->post(route('admin.users.invitation.resend', $user))->assertSessionHas('success');
        Notification::assertSentToTimes($user, UserInvitation::class, 2);
        auth()->guard('web')->logout();

        $this->get($firstUrl)->assertRedirect(route('login'));
        $this->get(preg_replace('/user=\d+|invitacion\/\d+/', 'invitacion/'.$this->administrator->id, $user->fresh()->invitationUrl()))->assertRedirect(route('login'));

        $currentUrl = $user->fresh()->invitationUrl();
        $this->get($currentUrl)->assertOk();

        $this->travel(User::INVITATION_DAYS + 1)->days();
        $this->post($currentUrl, ['password' => 'ClaveSegura2026', 'password_confirmation' => 'ClaveSegura2026', 'terms' => '1'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('pending', $user->fresh()->account_status);
    }

    public function test_invited_person_can_accept_with_google_using_the_invited_email(): void
    {
        $this->invite('vaquero@hatosoft.test');
        auth()->guard('web')->logout();
        Socialite::fake('google', GoogleUser::fake(['id' => 'google-sub-invited', 'email' => 'vaquero@hatosoft.test', 'email_verified' => true]));

        $this->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'vaquero@hatosoft.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google', $user->auth_method);
        $this->assertSame('active', $user->account_status);
        $this->assertFalse($user->hasPendingInvitation());
    }

    public function test_pending_invited_person_cannot_log_in_with_a_password_before_accepting(): void
    {
        $this->invite('vaquero@hatosoft.test');
        auth()->guard('web')->logout();

        $this->post(route('login.store'), ['email' => 'vaquero@hatosoft.test', 'password' => 'Cualquiera2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function invite(string $email): string
    {
        $this->actingAs($this->administrator)->post(route('admin.users.store'), [
            'name' => 'Pedro Vaquero',
            'email' => $email,
            'auth_method' => 'invitation',
            'roles' => [Role::findByName(AccessControl::OPERATOR_ROLE, 'web')->id],
            'farm_ids' => [$this->farm->id],
        ])->assertRedirect(route('admin.users.index'))->assertSessionHas('success');

        $user = User::query()->where('email', $email)->firstOrFail();
        Notification::assertSentTo($user, UserInvitation::class, fn (UserInvitation $notification): bool => $notification->inviter->is($this->administrator));

        return $user->invitationUrl();
    }
}
