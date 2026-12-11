<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Catálogo de módulos que se pueden vender por plan.
 *
 * Cada módulo agrupa rutas por su nombre. Las rutas que no pertenecen a ningún módulo (panel, animales, fincas,
 * usuarios, perfil, plan) son la base y siempre están disponibles; el superadministrador decide qué módulos trae cada plan.
 */
class ModuleCatalog
{
    /**
     * @var array<string, array{label: string, description: string, tone: string, routes: list<string>}>
     */
    public const MODULES = [
        'weights' => ['label' => 'Pesajes y crecimiento', 'description' => 'Registro de pesajes, ganancia diaria y curvas de crecimiento.', 'tone' => 'amber', 'routes' => ['weights.index', 'weights.create', 'weights.store']],
        'weight-estimator' => ['label' => 'Estimador de peso por cinta', 'description' => 'Peso aproximado con perímetro torácico y largo corporal.', 'tone' => 'amber', 'routes' => ['weights.estimate', 'weights.estimate.*']],
        'milk-production' => ['label' => 'Producción de leche', 'description' => 'Ordeños diarios, litros por vaca y por finca.', 'tone' => 'sky', 'routes' => ['milk-production.*', 'animals.production.*']],
        'reproduction' => ['label' => 'Reproducción', 'description' => 'Celos, servicios, preñeces, partos y pronóstico de calor.', 'tone' => 'pink', 'routes' => ['reproduction.*']],
        'animal-movements' => ['label' => 'Compras, ventas y traslados', 'description' => 'Entradas y salidas de animales entre fincas y terceros.', 'tone' => 'blue', 'routes' => ['animal-movements.*']],
        'paddocks' => ['label' => 'Potreros y rotación', 'description' => 'Potreros, carga animal, días de ocupación y descanso.', 'tone' => 'green', 'routes' => ['paddocks.*', 'farms.paddock-options']],
        'farm-maps' => ['label' => 'Mapa inteligente de fincas', 'description' => 'Linderos, catastro, suelos, relieve y mapa sin conexión.', 'tone' => 'sky', 'routes' => ['farm-maps.*', 'farms.map', 'farms.map.*', 'farms.landmarks.*']],
        'finance' => ['label' => 'Finanzas y costos', 'description' => 'Ingresos, gastos, valoración del hato y rentabilidad.', 'tone' => 'green', 'routes' => ['finance.*']],
        'cattle-prices' => ['label' => 'Precios del ganado', 'description' => 'Precios de referencia por categoría y su tendencia.', 'tone' => 'orange', 'routes' => ['cattle-prices.*']],
        'reports' => ['label' => 'Reportes', 'description' => 'Reportes del hato y exportación a Excel y PDF.', 'tone' => 'violet', 'routes' => ['reports.*']],
        'calendar' => ['label' => 'Calendario y recordatorios', 'description' => 'Vacunas, partos esperados y tareas de la finca.', 'tone' => 'teal', 'routes' => ['calendar.*']],
        'weather' => ['label' => 'Clima y consejos', 'description' => 'Pronóstico por finca con recomendaciones para el ganado.', 'tone' => 'sky', 'routes' => ['weather.*']],
        'medications' => ['label' => 'Calculadora de dosis', 'description' => 'Dosis de medicamentos según el peso del animal.', 'tone' => 'red', 'routes' => ['medications.*']],
        'assistant' => ['label' => 'Asistente del hato', 'description' => 'Preguntas en lenguaje natural sobre los datos de la finca.', 'tone' => 'teal', 'routes' => ['assistant.*']],
        'herd-insights' => ['label' => 'Alertas inteligentes del hato', 'description' => 'Detecta vacas vacías, partos atrasados, lotes que no ganan peso y caídas de leche.', 'tone' => 'orange', 'routes' => ['insights.*']],
        'workday' => ['label' => 'Modo jornada y lectura de chapetas', 'description' => 'Vacunar, desparasitar o pesar un lote marcando cada animal con la cámara.', 'tone' => 'green', 'routes' => ['workday.index']],
        'voice' => ['label' => 'Registro por voz', 'description' => 'Dicta partos, pesajes, leche y sanidad, y la app llena el registro.', 'tone' => 'violet', 'routes' => ['voice.*']],
        'activity-log' => ['label' => 'Bitácora de auditoría', 'description' => 'Quién cambió qué y cuándo.', 'tone' => 'gray', 'routes' => ['admin.activity-log.*']],
    ];

    /** Módulos que trae el plan gratuito al instalar. El superadministrador los puede cambiar. */
    public const DEFAULT_FREE_MODULES = ['weights', 'weight-estimator', 'calendar', 'weather', 'medications'];

    /**
     * @return array<string, array{label: string, description: string, tone: string, routes: list<string>}>
     */
    public static function all(): array
    {
        return self::MODULES;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::MODULES);
    }

    /**
     * Módulos que el usuario tiene en su plan.
     *
     * @return list<string>
     */
    public static function enabledFor(?User $user): array
    {
        return $user === null ? [] : array_values(array_filter(self::keys(), fn (string $module): bool => $user->hasModule($module)));
    }

    public static function label(string $module): string
    {
        return self::MODULES[$module]['label'] ?? $module;
    }

    /** Módulo al que pertenece una ruta, o null si la ruta es base o no se vende por separado. */
    public static function moduleForRoute(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        foreach (self::MODULES as $key => $module) {
            if (self::matches($routeName, $module['routes'])) {
                return $key;
            }
        }

        return null;
    }

    /** Atributo para un enlace del menú cuyo módulo no está en el plan del usuario: lo muestra con candado. */
    public static function navLockAttribute(string $routeName): string
    {
        $module = self::moduleForRoute($routeName);

        return $module !== null && auth()->user()?->hasModule($module) === false
            ? ' data-locked title="Disponible en un plan superior"'
            : '';
    }

    /**
     * @param  list<string>  $patterns
     */
    private static function matches(string $routeName, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (Str::is($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }
}
