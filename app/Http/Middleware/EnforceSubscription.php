<?php

namespace App\Http\Middleware;

use App\Services\Billing\ModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica el plan de la cuenta: bloquea los módulos que el plan no incluye, impide superar los límites de fincas,
 * animales y usuarios, y deja a las cuentas suspendidas solo en la página de su plan.
 */
class EnforceSubscription
{
    /** Rutas que crean recursos limitados por plan. */
    private const LIMITED_ROUTES = [
        'farms.store' => 'farms',
        'animals.store' => 'animals',
        'animals.import' => 'animals',
        'admin.users.store' => 'users',
    ];

    private const LIMIT_LABELS = ['farms' => 'fincas', 'animals' => 'animales activos', 'users' => 'usuarios'];

    /** Rutas disponibles aunque la cuenta esté suspendida. */
    private const ALWAYS_ALLOWED = ['billing.*', 'support.*', 'logout', 'profile.*', 'locale.update', 'offline.status'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = $user?->tenant;

        if (! $tenant || $user->isPlatformOwner()) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if ($routeName !== null && Str::is(self::ALWAYS_ALLOWED, $routeName)) {
            return $next($request);
        }

        if ($tenant->subscriptionState() === 'suspended') {
            return $this->deny($request, 'Tu cuenta está suspendida. Revisa tu plan o comunícate con soporte.', route('billing.index'));
        }

        $module = ModuleCatalog::moduleForRoute($routeName);

        if ($module !== null && ! $tenant->hasModule($module)) {
            return $this->deny(
                $request,
                'El módulo «'.ModuleCatalog::label($module).'» no está incluido en tu plan.',
                route('billing.locked', ['module' => $module]),
                flashMessage: false,
            );
        }

        $resource = self::LIMITED_ROUTES[$routeName] ?? null;

        if ($resource !== null && $tenant->reachedLimit($resource)) {
            $limit = $tenant->usage()[$resource]['limit'];
            $message = 'Tu plan '.$tenant->effectivePlan()?->name.' permite hasta '.$limit.' '.self::LIMIT_LABELS[$resource].'. Mejora tu plan para registrar más.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 403)
                : back()->withInput()->with('error', $message);
        }

        return $next($request);
    }

    /** La página de módulo bloqueado ya explica el motivo, así que ahí no se muestra además el aviso de error. */
    private function deny(Request $request, string $message, string $redirectTo, bool $flashMessage = true): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'upgrade_url' => route('billing.index')], 403);
        }

        $redirect = redirect()->to($redirectTo);

        return $flashMessage ? $redirect->with('error', $message) : $redirect;
    }
}
