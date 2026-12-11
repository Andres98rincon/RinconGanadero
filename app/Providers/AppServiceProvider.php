<?php

namespace App\Providers;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\Paddock;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Policies\AnimalPolicy;
use App\Policies\FarmPolicy;
use App\Policies\PaddockPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.rincon');

        RateLimiter::for('geospatial', fn (Request $request): Limit => Limit::perMinute(60)->by('geo|'.($request->user()?->id ?: $request->ip())));

        View::composer('layouts.app', function (\Illuminate\View\View $view): void {
            $user = auth()->user();
            $view->with('unreadNotificationsCount', $user instanceof User && $user->can('animals.view')
                ? $user->unreadNotifications()->count()
                : 0);
            $view->with('subscriptionTenant', $user instanceof User && ! $user->isPlatformOwner() ? $user->tenant : null);
            $view->with('pendingPlatformPayments', $user instanceof User && $user->isPlatformOwner()
                ? SubscriptionPayment::query()->where('status', 'pending')->count()
                : 0);
        });

        Blade::if('module', fn (string $module): bool => (bool) auth()->user()?->hasModule($module));
        Blade::directive('navLock', fn (string $routeName): string => "<?php echo \\App\\Services\\Billing\\ModuleCatalog::navLockAttribute({$routeName}); ?>");

        Gate::before(fn (User $user): ?bool => $user->hasRole('superadministrador') ? true : null);
        Gate::define('platform.manage', fn (User $user): bool => $user->isPlatformOwner());
        Gate::define('support.use', fn (User $user): bool => $user->tenant_id !== null && ! $user->isPlatformOwner());
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User) {
                activity('authentication')
                    ->causedBy($event->user)
                    ->event('logout')
                    ->log('Cerró sesión');
            }
        });

        Gate::policy(Animal::class, AnimalPolicy::class);
        Gate::policy(Farm::class, FarmPolicy::class);
        Gate::policy(Paddock::class, PaddockPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
    }
}
