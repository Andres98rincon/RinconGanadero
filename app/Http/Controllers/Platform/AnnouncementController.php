<?php

namespace App\Http\Controllers\Platform;

use App\AccessControl;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Avisos generales del dueño de la plataforma a sus clientes. Llegan a la campana de notificaciones.
 */
class AnnouncementController extends Controller
{
    public function create(): View
    {
        return view('platform.announcements', [
            'plans' => Plan::query()->orderBy('sort_order')->get(),
            'tenants' => Tenant::query()->orderBy('name')->get(['id', 'name']),
            'states' => Tenant::STATE_LABELS,
            'history' => Activity::query()
                ->where('log_name', 'platform')
                ->where('event', 'announcement')
                ->latest()
                ->limit(20)
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'audience' => ['required', Rule::in(['all', 'plan', 'state', 'tenant'])],
            'plan_id' => ['nullable', 'required_if:audience,plan', 'integer', Rule::exists('plans', 'id')],
            'state' => ['nullable', 'required_if:audience,state', Rule::in(array_keys(Tenant::STATE_LABELS))],
            'tenant_id' => ['nullable', 'required_if:audience,tenant', 'integer', Rule::exists('tenants', 'id')],
            'recipients' => ['required', Rule::in(['all', 'admins'])],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'url' => ['nullable', 'url:https', 'max:255'],
        ], [
            'plan_id.required_if' => 'Elige el plan.',
            'state.required_if' => 'Elige el estado de la suscripción.',
            'tenant_id.required_if' => 'Elige el cliente.',
        ]);

        $tenantIds = $this->audienceTenantIds($validated);
        $users = User::query()
            ->whereIn('tenant_id', $tenantIds)
            ->when($validated['recipients'] === 'admins', fn ($query) => $query->role(AccessControl::ADMIN_ROLE))
            ->get()
            ->reject(fn (User $user): bool => $user->isPlatformOwner());

        if ($users->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => 'Ningún usuario coincide con ese grupo de clientes.']);
        }

        Notification::send($users, new PlatformNotification('announcement', $validated['title'], $validated['body'], $validated['url'] ?? null));

        activity('platform')
            ->causedBy($request->user())
            ->event('announcement')
            ->withProperties([
                'title' => $validated['title'],
                'audience' => $validated['audience'],
                'recipients' => $validated['recipients'],
                'tenants' => count($tenantIds),
                'users' => $users->count(),
            ])
            ->log($validated['title']);

        return to_route('platform.announcements.create')->with('success', "Aviso enviado a {$users->count()} usuarios de ".count($tenantIds).' clientes.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<int>
     */
    private function audienceTenantIds(array $validated): array
    {
        $tenants = Tenant::query()->with('plan')
            ->when($validated['audience'] === 'plan', fn ($query) => $query->where('plan_id', $validated['plan_id']))
            ->when($validated['audience'] === 'tenant', fn ($query) => $query->whereKey($validated['tenant_id']))
            ->get();

        if ($validated['audience'] === 'state') {
            $tenants = $tenants->filter(fn (Tenant $tenant): bool => $tenant->subscriptionState() === $validated['state']);
        }

        return $tenants->modelKeys();
    }
}
