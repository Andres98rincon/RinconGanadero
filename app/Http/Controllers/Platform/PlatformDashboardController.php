<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Resumen del negocio para el dueño de la plataforma: clientes, ingresos recurrentes y pagos por validar.
 */
class PlatformDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $state = (string) $request->query('estado', '');

        $tenants = Tenant::query()
            ->with('plan')
            ->withCount(['users', 'farms'])
            ->withExists(['users as owner_email_unverified' => fn ($query) => $query
                ->whereColumn('users.email', 'tenants.contact_email')
                ->whereNull('users.email_verified_at')])
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('contact_email', 'like', "%{$search}%")))
            ->latest()
            ->get();

        $states = $tenants->mapWithKeys(fn (Tenant $tenant): array => [$tenant->getKey() => $tenant->subscriptionState()]);

        if ($state !== '' && array_key_exists($state, Tenant::STATE_LABELS)) {
            $tenants = $tenants->filter(fn (Tenant $tenant): bool => $states[$tenant->getKey()] === $state)->values();
        }

        $allTenants = Tenant::query()->with('plan')->get();
        $payingTenants = $allTenants->filter(fn (Tenant $tenant): bool => in_array($tenant->subscriptionState(), ['active', 'grace'], true) && $tenant->current_period_ends_at !== null);
        $expiringSoon = $allTenants
            ->filter(function (Tenant $tenant): bool {
                $days = $tenant->daysUntilRenewal();

                return in_array($tenant->subscriptionState(), ['active', 'trial', 'grace', 'read_only'], true) && $days !== null && $days <= 15;
            })
            ->sortBy(fn (Tenant $tenant): int => $tenant->daysUntilRenewal())
            ->values();

        return view('platform.index', [
            'expiringSoon' => $expiringSoon,
            'stateCounts' => $allTenants->countBy(fn (Tenant $tenant): string => $tenant->subscriptionState()),
            'usageStats' => [
                'farms' => Farm::query()->withoutGlobalScopes()->whereNull('deleted_at')->count(),
                'animals' => Animal::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'active')->count(),
                'users' => User::query()->count(),
                'activeUsers' => Activity::query()->where('log_name', 'authentication')->whereIn('event', ['password_login', 'google_login', 'signup'])->where('created_at', '>=', now()->subDays(30))->distinct()->count('causer_id'),
                'newThisMonth' => Tenant::query()->where('created_at', '>=', now()->startOfMonth())->count(),
                'openTickets' => SupportTicket::query()->whereIn('status', ['open', 'waiting'])->count(),
            ],
            'tenants' => $tenants,
            'states' => $states,
            'filters' => ['q' => $search, 'estado' => $state],
            'stats' => [
                'tenants' => Tenant::query()->count(),
                'paying' => $payingTenants->count(),
                'monthlyRecurring' => $payingTenants->sum(fn (Tenant $tenant): float => $tenant->billing_cycle === 'yearly'
                    ? $tenant->plan->priceFor('yearly') / 12
                    : $tenant->plan->priceFor('monthly')),
                'pendingPayments' => SubscriptionPayment::query()->where('status', 'pending')->count(),
                'collectedThisMonth' => (float) SubscriptionPayment::query()->where('status', 'approved')->where('reviewed_at', '>=', now()->startOfMonth())->sum('amount'),
            ],
            'plans' => Plan::query()->withCount('tenants')->orderBy('sort_order')->get(),
        ]);
    }
}
