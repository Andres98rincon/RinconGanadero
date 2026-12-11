<?php

namespace App;

class AccessControl
{
    public const SUPER_ADMIN_ROLE = 'superadministrador';

    public const ADMIN_ROLE = 'administrador';

    public const OPERATOR_ROLE = 'operador';

    public const PERMISSION_LABELS = [
        'dashboard.view' => 'Consultar el panel general',
        'animals.view' => 'Consultar animales',
        'animals.create' => 'Registrar animales',
        'animals.update' => 'Editar animales y sus eventos',
        'animals.delete' => 'Archivar animales',
        'farms.view' => 'Consultar fincas',
        'farms.create' => 'Registrar fincas',
        'farms.update' => 'Editar fincas',
        'farms.delete' => 'Archivar fincas',
        'paddocks.view' => 'Consultar potreros',
        'paddocks.create' => 'Registrar potreros',
        'paddocks.update' => 'Editar potreros',
        'paddocks.delete' => 'Archivar potreros',
        'farm-maps.view' => 'Consultar el mapa inteligente de fincas',
        'farm-maps.manage' => 'Editar linderos, potreros e infraestructura en el mapa',
        'animal-movements.view' => 'Consultar compras, ventas y traslados',
        'animal-movements.create' => 'Registrar compras, ventas y traslados',
        'reproduction.view' => 'Consultar reproducción',
        'reproduction.create' => 'Registrar eventos reproductivos',
        'milk-production.view' => 'Consultar producción de leche',
        'milk-production.create' => 'Registrar producción de leche',
        'milk-production.update' => 'Editar registros de producción',
        'weights.view' => 'Consultar pesajes',
        'weights.create' => 'Registrar pesajes',
        'finance.view' => 'Consultar finanzas y costos',
        'finance.transactions.create' => 'Registrar ingresos y gastos',
        'finance.valuations.create' => 'Valorar animales',
        'reports.view' => 'Consultar reportes',
        'reports.export' => 'Exportar reportes',
        'users.view' => 'Consultar usuarios',
        'users.create' => 'Crear usuarios',
        'users.update' => 'Editar usuarios',
        'users.delete' => 'Eliminar usuarios',
        'roles.view' => 'Consultar roles',
        'roles.create' => 'Crear roles',
        'roles.update' => 'Editar roles',
        'roles.delete' => 'Eliminar roles',
        'permissions.manage' => 'Administrar permisos del sistema',
        'animals.import' => 'Importar animales',
        'animals.export' => 'Exportar animales',
        'activity-log.view' => 'Consultar bitácora de auditoría',
        'backups.manage' => 'Administrar copias de seguridad',
        'catalogs.manage' => 'Administrar especies y razas',
        'billing.manage' => 'Consultar el plan de la cuenta y reportar pagos',
    ];

    /**
     * Nombre visible y color de cada grupo de permisos (prefijo antes del punto), en el orden en que se muestran.
     *
     * @var array<string, array{label: string, tone: string}>
     */
    public const PERMISSION_GROUPS = [
        'dashboard' => ['label' => 'Panel general', 'tone' => 'teal'],
        'animals' => ['label' => 'Animales', 'tone' => 'green'],
        'weights' => ['label' => 'Pesajes', 'tone' => 'amber'],
        'milk-production' => ['label' => 'Producción de leche', 'tone' => 'sky'],
        'reproduction' => ['label' => 'Reproducción', 'tone' => 'pink'],
        'animal-movements' => ['label' => 'Compras, ventas y traslados', 'tone' => 'blue'],
        'farms' => ['label' => 'Fincas', 'tone' => 'amber'],
        'paddocks' => ['label' => 'Potreros', 'tone' => 'green'],
        'farm-maps' => ['label' => 'Mapa de fincas', 'tone' => 'sky'],
        'finance' => ['label' => 'Finanzas', 'tone' => 'green'],
        'reports' => ['label' => 'Reportes', 'tone' => 'violet'],
        'users' => ['label' => 'Usuarios', 'tone' => 'blue'],
        'roles' => ['label' => 'Roles', 'tone' => 'violet'],
        'permissions' => ['label' => 'Permisos del sistema', 'tone' => 'red'],
        'activity-log' => ['label' => 'Bitácora de auditoría', 'tone' => 'gray'],
        'backups' => ['label' => 'Copias de seguridad', 'tone' => 'teal'],
        'catalogs' => ['label' => 'Especies y razas', 'tone' => 'amber'],
        'billing' => ['label' => 'Plan y pagos', 'tone' => 'amber'],
    ];

    /**
     * Administrador de una cuenta cliente. No incluye catalogs.manage: especies y razas son compartidas por todas
     * las cuentas y solo las administra el dueño de la plataforma.
     */
    public const ADMIN_PERMISSIONS = [
        'dashboard.view',
        'animals.view', 'animals.create', 'animals.update', 'animals.delete',
        'farms.view', 'farms.create', 'farms.update', 'farms.delete',
        'paddocks.view', 'paddocks.create', 'paddocks.update', 'paddocks.delete',
        'farm-maps.view', 'farm-maps.manage',
        'animal-movements.view', 'animal-movements.create',
        'reproduction.view', 'reproduction.create',
        'milk-production.view', 'milk-production.create', 'milk-production.update',
        'weights.view', 'weights.create',
        'finance.view', 'finance.transactions.create', 'finance.valuations.create',
        'reports.view', 'reports.export',
        'users.view', 'users.create', 'users.update', 'users.delete',
        'animals.import', 'animals.export', 'activity-log.view',
        'billing.manage',
    ];

    public const OPERATOR_PERMISSIONS = [
        'dashboard.view',
        'animals.view', 'animals.create', 'animals.update',
        'farms.view',
        'paddocks.view',
        'farm-maps.view',
        'animal-movements.view', 'animal-movements.create',
        'reproduction.view', 'reproduction.create',
        'milk-production.view', 'milk-production.create', 'milk-production.update',
        'weights.view', 'weights.create',
        'finance.view',
        'reports.view',
        'animals.export',
    ];

    /**
     * @return array<string, array<string, string>>
     */
    public static function permissionGroups(): array
    {
        $groups = [];

        foreach (self::PERMISSION_LABELS as $name => $label) {
            $groupName = str_contains($name, '.') ? str($name)->before('.')->replace('-', ' ')->title()->toString() : 'Sistema';
            $groups[$groupName][$name] = $label;
        }

        ksort($groups);

        return $groups;
    }
}
