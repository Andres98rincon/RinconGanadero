<?php

namespace App\Services;

use App\AccessControl;
use App\Models\User;
use App\Services\Billing\ModuleCatalog;
use Closure;
use Illuminate\Http\Request;

/**
 * Menú de la aplicación: cada módulo tiene su propia entrada, siempre en el mismo lugar. Solo comparten entrada los
 * módulos casi iguales (por ejemplo usuarios, roles y permisos), que se abren con pestañas dentro de la página.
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
                    $hubs[] = [...$hub, 'label' => count($items) === 1 ? $items[0]['label'] : $hub['label'], 'items' => $items];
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
                    $this->hub('dashboard', __('ui.menu.dashboard'), '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>', [
                        $this->item(__('ui.menu.dashboard'), 'dashboard', ['dashboard'], $can('dashboard.view'), field: true),
                    ]),
                    $this->hub('animals', __('ui.menu.animals'), '<path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/>', [
                        $this->item(__('ui.menu.animals'), 'animals.index', ['animals.*'], $can('animals.view'), except: ['animals.production.*'], field: true),
                    ]),
                    $this->hub('workday', 'Modo jornada', '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>', [
                        $this->item('Modo jornada', 'workday.index', ['workday.*'], $can('animals.view'), field: true),
                    ]),
                    $this->hub('voice', 'Registro por voz', '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4"/>', [
                        $this->item('Registro por voz', 'voice.index', ['voice.*'], $can('animals.view'), field: true),
                    ]),
                    $this->hub('calendar', __('ui.menu.calendar'), '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>', [
                        $this->item(__('ui.menu.calendar'), 'calendar.index', ['calendar.*'], $can('animals.view'), field: true),
                    ]),
                    $this->hub('alerts', 'Alertas y notificaciones', '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>', [
                        $this->item('Alertas del hato', 'insights.index', ['insights.*'], $can('animals.view'), field: true),
                        $this->item(__('ui.menu.notifications'), 'notifications.index', ['notifications.*'], $can('animals.view'), badge: 'notifications', field: true),
                    ]),
                    $this->hub('weekly-summary', 'Resumen semanal', '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 13h3M8 17h8"/>', [
                        $this->item('Resumen semanal', 'weekly-summary.show', ['weekly-summary.*'], $can('dashboard.view')),
                    ]),
                    $this->hub('offline', __('ui.menu.field_mode'), '<path d="M12 20h.01"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M5 13a10 10 0 0 1 5.2-2.8M19 13a10 10 0 0 0-2-1.5"/><path d="m2 2 20 20"/>', [
                        $this->item(__('ui.menu.field_mode'), 'offline.app', ['offline.app'], $can('animals.view'), field: true),
                    ]),
                ],
            ],
            [
                'label' => 'Salud y producción',
                'admin' => false,
                'hubs' => [
                    $this->hub('milk-production', __('ui.menu.milk'), '<path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/><path d="M9 16a3 3 0 0 0 3 3"/>', [
                        $this->item(__('ui.menu.milk'), 'milk-production.index', ['milk-production.*', 'animals.production.*'], $can('milk-production.view'), field: true),
                    ]),
                    $this->hub('reproduction', __('ui.menu.reproduction'), '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/>', [
                        $this->item(__('ui.menu.reproduction'), 'reproduction.index', ['reproduction.*'], $can('reproduction.view'), field: true),
                    ]),
                    $this->hub('weights', __('ui.menu.weights'), '<path d="M3 17 9 11l4 4 8-9"/><path d="M15 6h6v6M4 21h16"/>', [
                        $this->item('Pesajes', 'weights.index', ['weights.*'], $can('weights.view'), except: ['weights.estimate', 'weights.estimate.*'], field: true),
                        $this->item('Pesar con cinta', 'weights.estimate', ['weights.estimate', 'weights.estimate.*'], $can('weights.view'), field: true),
                    ]),
                    $this->hub('medications', __('ui.menu.medications'), '<path d="m18 2 4 4M17 7l3-3M19 9 8.7 19.3a1 1 0 0 1-1.4 0l-2.6-2.6a1 1 0 0 1 0-1.4L15 5M9 11l4 4M5 19l-3 3M14 4l6 6"/>', [
                        $this->item(__('ui.menu.medications'), 'medications.dose', ['medications.*'], $can('animals.view'), field: true),
                    ]),
                ],
            ],
            [
                'label' => 'Fincas y movimientos',
                'admin' => false,
                'hubs' => [
                    $this->hub('farms', __('ui.menu.farms'), '<path d="M3 21V9l9-6 9 6v12"/><path d="M7 21v-8h10v8M10 13v3m4-3v3M2 21h20"/>', [
                        $this->item(__('ui.menu.farms'), 'farms.index', ['farms.*'], $can('farms.view'), except: ['farms.map*']),
                    ]),
                    $this->hub('farm-maps', __('ui.menu.farm_maps'), '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15m6-12v15"/>', [
                        $this->item(__('ui.menu.farm_maps'), 'farm-maps.index', ['farms.map*', 'farm-maps.*'], $can('farm-maps.view')),
                    ]),
                    $this->hub('paddocks', __('ui.menu.paddocks'), '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18m6-18v18"/>', [
                        $this->item(__('ui.menu.paddocks'), 'paddocks.index', ['paddocks.*'], $can('paddocks.view'), field: true),
                    ]),
                    $this->hub('weather', __('ui.menu.weather'), '<path d="M7 17a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 10a3.5 3.5 0 0 1 0 7z"/><path d="m9 20-1 2m5-2-1 2m5-2-1 2"/>', [
                        $this->item(__('ui.menu.weather'), 'weather.index', ['weather.*'], $can('farms.view'), field: true),
                    ]),
                    $this->hub('animal-movements', __('ui.menu.movements'), '<path d="M7 7h14m0 0-4-4m4 4-4 4M17 17H3m0 0 4 4m-4-4 4-4"/>', [
                        $this->item(__('ui.menu.movements'), 'animal-movements.index', ['animal-movements.*'], $can('animal-movements.view')),
                    ]),
                ],
            ],
            [
                'label' => 'Finanzas y reportes',
                'admin' => false,
                'hubs' => [
                    $this->hub('finance', __('ui.menu.finance'), '<ellipse cx="12" cy="12" rx="9" ry="9"/><path d="M15.5 8.5c-.7-.7-1.8-1-3.1-1-1.7 0-2.9.8-2.9 2s1 1.8 2.8 2.2l.8.2c1.8.4 2.9 1 2.9 2.3s-1.3 2.3-3.3 2.3c-1.4 0-2.7-.5-3.5-1.3M12 5.5v13"/>', [
                        $this->item(__('ui.menu.finance'), 'finance.index', ['finance.*'], $can('finance.view')),
                    ]),
                    $this->hub('cattle-prices', __('ui.menu.cattle_prices'), '<path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 6-6"/><path d="M16 7h4v4"/>', [
                        $this->item(__('ui.menu.cattle_prices'), 'cattle-prices.index', ['cattle-prices.*'], $can('finance.view')),
                    ]),
                    $this->hub('reports', __('ui.menu.reports'), '<path d="M5 3h10l4 4v14H5z"/><path d="M15 3v5h5M8 13h8m-8 4h8"/>', [
                        $this->item(__('ui.menu.reports'), 'reports.index', ['reports.*'], $can('reports.view')),
                    ]),
                ],
            ],
            [
                'label' => 'Administración',
                'admin' => true,
                'hubs' => [
                    $this->hub('platform', 'Plataforma', '<path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5z"/>', [
                        $this->item('Plataforma', 'platform.index', ['platform.*'], $can('platform.manage'), badge: 'platform'),
                    ]),
                    $this->hub('billing', 'Mi plan', '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>', [
                        $this->item('Mi plan', 'billing.index', ['billing.*'], fn (User $user): bool => $user->tenant_id !== null && $user->can('billing.manage') && ! $user->isPlatformOwner(), except: ['billing.locked']),
                    ]),
                    $this->hub('support', 'Soporte y PQR', '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5v.2M12 16.5h.01"/>', [
                        $this->item('Soporte y PQR', 'support.index', ['support.*'], $can('support.use')),
                    ]),
                    $this->hub('access', 'Usuarios y accesos', '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 8v6m3-3h-6"/>', [
                        $this->item(__('ui.menu.users'), 'admin.users.index', ['admin.users.*'], $can('users.view')),
                        $this->item(__('ui.menu.roles'), 'admin.roles.index', ['admin.roles.*'], $can('roles.view')),
                        $this->item(__('ui.menu.permissions'), 'admin.permissions.index', ['admin.permissions.*'], $can('permissions.manage')),
                    ]),
                    $this->hub('species', 'Especies y razas', '<path d="M4 5h16M4 12h16M4 19h10"/><circle cx="19" cy="19" r="2"/>', [
                        $this->item('Especies y razas', 'admin.species.index', ['admin.species.*', 'admin.breeds.*'], $can('catalogs.manage')),
                    ]),
                    $this->hub('activity-log', __('ui.menu.activity'), '<path d="M3 12h4l3-8 4 16 3-8h4"/><circle cx="12" cy="12" r="10"/>', [
                        $this->item(__('ui.menu.activity'), 'admin.activity-log.index', ['admin.activity-log.*'], $can('activity-log.view')),
                    ]),
                    $this->hub('backups', __('ui.menu.backups'), '<path d="M12 3v12m-5-5 5 5 5-5"/><path d="M4 17v4h16v-4"/>', [
                        $this->item(__('ui.menu.backups'), 'admin.backups.index', ['admin.backups.*'], fn (User $user): bool => $user->hasRole(AccessControl::SUPER_ADMIN_ROLE) && $user->can('backups.manage')),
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
