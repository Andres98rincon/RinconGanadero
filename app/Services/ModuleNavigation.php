<?php

namespace App\Services;

use App\AccessControl;
use App\Models\User;
use App\Services\Billing\ModuleCatalog;
use Closure;
use Illuminate\Http\Request;

/**
 * Menú de la aplicación agrupado: cada entrada del menú lateral es un grupo de módulos relacionados
 * (por ejemplo "Fincas" reúne fincas, mapa, potreros y clima) y dentro de cada módulo se muestran pestañas
 * para saltar entre los demás del mismo grupo.
 *
 * @phpstan-type NavItem array{label: string, route: string, active: list<string>, except?: list<string>, visible: Closure(User): bool, badge?: string, field: bool}
 * @phpstan-type NavHub array{key: string, label: string, icon: string, items: list<NavItem>}
 */
class ModuleNavigation
{
    public function __construct(private readonly Request $request) {}

    /**
     * Secciones del menú lateral con solo los grupos y módulos que el usuario puede ver.
     *
     * @return list<array{label: string, admin: bool, hubs: list<NavHub>}>
     */
    public function sectionsFor(User $user): array
    {
        $sections = [];
        $fieldOnly = self::isFieldWorker($user);

        foreach ($this->definition() as $section) {
            $hubs = [];

            foreach ($section['hubs'] as $hub) {
                $items = array_values(array_filter($hub['items'], fn (array $item): bool => $this->canSee($user, $item, $fieldOnly)));

                if ($items !== []) {
                    $hubs[] = [...$hub, 'items' => $items];
                }
            }

            if ($hubs !== []) {
                $sections[] = [...$section, 'hubs' => $hubs];
            }
        }

        return $sections;
    }

    /**
     * El grupo del módulo abierto, si tiene más de un módulo visible (para mostrar las pestañas).
     *
     * @return NavHub|null
     */
    public function currentHubFor(User $user): ?array
    {
        foreach ($this->sectionsFor($user) as $section) {
            foreach ($section['hubs'] as $hub) {
                if (count($hub['items']) > 1 && $this->isHubActive($hub)) {
                    return $hub;
                }
            }
        }

        return null;
    }

    /**
     * Módulos de pago que el plan de la cuenta no incluye: se muestran en la sección «Plus» del menú y llevan
     * a su página con la demostración. El personal de campo y el dueño de la plataforma no la ven.
     *
     * @return list<array{module: string, label: string}>
     */
    public function plusModulesFor(User $user): array
    {
        if ($user->tenant_id === null || $user->isPlatformOwner() || self::isFieldWorker($user)) {
            return [];
        }

        $modules = [];

        foreach (ModuleCatalog::all() as $module => $details) {
            if (! $user->hasModule($module)) {
                $modules[] = ['module' => $module, 'label' => $details['label']];
            }
        }

        return $modules;
    }

    /**
     * Quien solo tiene el rol de operador trabaja en el campo: ve únicamente los módulos de campo.
     */
    public static function isFieldWorker(User $user): bool
    {
        return $user->hasRole(AccessControl::OPERATOR_ROLE)
            && ! $user->hasAnyRole([AccessControl::ADMIN_ROLE, AccessControl::SUPER_ADMIN_ROLE]);
    }

    /**
     * Un módulo aparece si el usuario tiene permiso, si su plan lo incluye (los que no, ni se muestran) y,
     * para el personal de campo, si es un módulo de campo.
     *
     * @param  NavItem  $item
     */
    private function canSee(User $user, array $item, bool $fieldOnly): bool
    {
        if ($fieldOnly && ! $item['field']) {
            return false;
        }

        $module = ModuleCatalog::moduleForRoute($item['route']);

        return ($module === null || $user->hasModule($module)) && ($item['visible'])($user);
    }

    /**
     * @param  NavItem  $item
     */
    public function isItemActive(array $item): bool
    {
        return $this->request->routeIs(...$item['active'])
            && ! (isset($item['except']) && $this->request->routeIs(...$item['except']));
    }

    /**
     * @param  NavHub  $hub
     */
    public function isHubActive(array $hub): bool
    {
        foreach ($hub['items'] as $item) {
            if ($this->isItemActive($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{label: string, admin: bool, hubs: list<NavHub>}>
     */
    private function definition(): array
    {
        $can = fn (string $ability): Closure => fn (User $user): bool => $user->can($ability);

        return [
            [
                'label' => 'Día a día',
                'admin' => false,
                'hubs' => [
                    $this->hub('dashboard', 'Panel general', '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>', [
                        $this->item('Panel general', 'dashboard', ['dashboard'], $can('dashboard.view'), field: true),
                    ]),
                    $this->hub('animals', 'Animales', '<path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/>', [
                        $this->item('Inventario animal', 'animals.index', ['animals.*'], $can('animals.view'), except: ['animals.production.*'], field: true),
                    ]),
                    $this->hub('field', 'Trabajo de campo', '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>', [
                        $this->item('Modo jornada', 'workday.index', ['workday.*'], $can('animals.view'), field: true),
                        $this->item('Registro por voz', 'voice.index', ['voice.*'], $can('animals.view'), field: true),
                        $this->item('Sin conexión', 'offline.app', ['offline.app'], $can('animals.view'), field: true),
                        $this->item('Dosis de medicamentos', 'medications.dose', ['medications.*'], $can('animals.view'), field: true),
                    ]),
                    $this->hub('alerts', 'Avisos', '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>', [
                        $this->item('Alertas del hato', 'insights.index', ['insights.*'], $can('animals.view'), field: true),
                        $this->item('Notificaciones', 'notifications.index', ['notifications.*'], $can('animals.view'), badge: 'notifications', field: true),
                        $this->item('Resumen semanal', 'weekly-summary.show', ['weekly-summary.*'], $can('dashboard.view')),
                    ]),
                    $this->hub('calendar', 'Calendario', '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>', [
                        $this->item('Calendario ganadero', 'calendar.index', ['calendar.*'], $can('animals.view'), field: true),
                    ]),
                ],
            ],
            [
                'label' => 'Producción y fincas',
                'admin' => false,
                'hubs' => [
                    $this->hub('production', 'Producción', '<path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/><path d="M9 16a3 3 0 0 0 3 3"/>', [
                        $this->item('Leche', 'milk-production.index', ['milk-production.*', 'animals.production.*'], $can('milk-production.view'), field: true),
                        $this->item('Reproducción', 'reproduction.index', ['reproduction.*'], $can('reproduction.view'), field: true),
                        $this->item('Pesajes', 'weights.index', ['weights.*'], $can('weights.view'), field: true),
                    ]),
                    $this->hub('farms', 'Fincas', '<path d="M3 21V9l9-6 9 6v12"/><path d="M7 21v-8h10v8M10 13v3m4-3v3M2 21h20"/>', [
                        $this->item('Mis fincas', 'farms.index', ['farms.*'], $can('farms.view'), except: ['farms.map*']),
                        $this->item('Mapa', 'farm-maps.index', ['farms.map*', 'farm-maps.*'], $can('farm-maps.view')),
                        $this->item('Potreros', 'paddocks.index', ['paddocks.*'], $can('paddocks.view'), field: true),
                        $this->item('Clima y lluvias', 'weather.index', ['weather.*'], $can('farms.view'), field: true),
                    ]),
                ],
            ],
            [
                'label' => 'Negocio',
                'admin' => false,
                'hubs' => [
                    $this->hub('business', 'Finanzas y ventas', '<ellipse cx="12" cy="12" rx="9" ry="9"/><path d="M15.5 8.5c-.7-.7-1.8-1-3.1-1-1.7 0-2.9.8-2.9 2s1 1.8 2.8 2.2l.8.2c1.8.4 2.9 1 2.9 2.3s-1.3 2.3-3.3 2.3c-1.4 0-2.7-.5-3.5-1.3M12 5.5v13"/>', [
                        $this->item('Finanzas', 'finance.index', ['finance.*'], $can('finance.view')),
                        $this->item('Compras, ventas y traslados', 'animal-movements.index', ['animal-movements.*'], $can('animal-movements.view')),
                        $this->item('Precios del ganado', 'cattle-prices.index', ['cattle-prices.*'], $can('finance.view')),
                    ]),
                    $this->hub('reports', 'Reportes', '<path d="M5 3h10l4 4v14H5z"/><path d="M15 3v5h5M8 13h8m-8 4h8"/>', [
                        $this->item('Reportes', 'reports.index', ['reports.*'], $can('reports.view')),
                    ]),
                ],
            ],
            [
                'label' => 'Cuenta',
                'admin' => true,
                'hubs' => [
                    $this->hub('platform', 'Plataforma', '<path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5z"/>', [
                        $this->item('Plataforma', 'platform.index', ['platform.*'], $can('platform.manage'), badge: 'platform'),
                    ]),
                    $this->hub('account', 'Mi plan y soporte', '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>', [
                        $this->item('Mi plan', 'billing.index', ['billing.*'], except: ['billing.locked'], visible: fn (User $user): bool => $user->tenant_id !== null && $user->can('billing.manage') && ! $user->isPlatformOwner()),
                        $this->item('Soporte y PQR', 'support.index', ['support.*'], $can('support.use')),
                    ]),
                    $this->hub('access', 'Usuarios y accesos', '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 8v6m3-3h-6"/>', [
                        $this->item('Usuarios', 'admin.users.index', ['admin.users.*'], $can('users.view')),
                        $this->item('Roles', 'admin.roles.index', ['admin.roles.*'], $can('roles.view')),
                        $this->item('Permisos', 'admin.permissions.index', ['admin.permissions.*'], $can('permissions.manage')),
                    ]),
                    $this->hub('settings', 'Configuración', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>', [
                        $this->item('Especies y razas', 'admin.species.index', ['admin.species.*', 'admin.breeds.*'], $can('catalogs.manage')),
                        $this->item('Bitácora', 'admin.activity-log.index', ['admin.activity-log.*'], $can('activity-log.view')),
                        $this->item('Copias de seguridad', 'admin.backups.index', ['admin.backups.*'], fn (User $user): bool => $user->hasRole(AccessControl::SUPER_ADMIN_ROLE) && $user->can('backups.manage')),
                    ]),
                ],
            ],
        ];
    }

    /**
     * @param  list<NavItem>  $items
     * @return NavHub
     */
    private function hub(string $key, string $label, string $icon, array $items): array
    {
        return ['key' => $key, 'label' => $label, 'icon' => $icon, 'items' => $items];
    }

    /**
     * @param  list<string>  $active
     * @param  Closure(User): bool  $visible
     * @param  list<string>  $except
     * @return NavItem
     */
    private function item(string $label, string $route, array $active, Closure $visible, array $except = [], ?string $badge = null, bool $field = false): array
    {
        return array_filter([
            'label' => $label,
            'route' => $route,
            'active' => $active,
            'except' => $except ?: null,
            'visible' => $visible,
            'badge' => $badge,
            'field' => $field,
        ], fn (mixed $value): bool => $value !== null);
    }
}
