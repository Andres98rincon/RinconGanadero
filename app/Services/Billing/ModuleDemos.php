<?php

namespace App\Services\Billing;

/**
 * Demostraciones animadas de los módulos de pago que se muestran en la página del candado. Cada demostración
 * tiene sus pasos (subtítulos) aquí y su escena en resources/views/billing/demos/scenes/{módulo}.blade.php.
 */
class ModuleDemos
{
    /**
     * @var array<string, array{path: string, steps: list<array{title: string, text: string}>}>
     */
    public const DEMOS = [
        'finance' => ['path' => 'finanzas', 'steps' => [
            ['title' => 'Registra cada gasto', 'text' => 'Vacunas, sal, jornales o combustible en segundos, por finca.'],
            ['title' => 'Mira tu balance', 'text' => 'Ingresos, gastos y utilidad del mes, siempre al día.'],
            ['title' => 'Sabe en qué se va la plata', 'text' => 'Gastos por categoría para decidir dónde ahorrar.'],
        ]],
        'reproduction' => ['path' => 'reproduccion', 'steps' => [
            ['title' => 'Registra el servicio', 'text' => 'Celo, monta o inseminación de cada vaca con un toque.'],
            ['title' => 'Confirma la preñez', 'text' => 'La palpación queda en la línea de tiempo de la vaca.'],
            ['title' => 'Prepárate para el parto', 'text' => 'Fecha probable de parto y aviso unos días antes.'],
        ]],
        'milk-production' => ['path' => 'leche', 'steps' => [
            ['title' => 'Anota el ordeño', 'text' => 'Litros de la mañana y de la tarde por vaca.'],
            ['title' => 'Litros por día', 'text' => 'La producción de la semana y si va subiendo o bajando.'],
            ['title' => 'Tus mejores vacas', 'text' => 'Quién produce más para decidir con datos.'],
        ]],
        'paddocks' => ['path' => 'potreros', 'steps' => [
            ['title' => 'Todos tus potreros', 'text' => 'Ocupados, en descanso o listos para pastoreo, de un vistazo.'],
            ['title' => 'Mueve el lote', 'text' => 'Rota el ganado al potrero que ya descansó lo suficiente.'],
            ['title' => 'Controla el descanso', 'text' => 'Días de descanso y de ocupación de cada potrero.'],
        ]],
        'farm-maps' => ['path' => 'mapa', 'steps' => [
            ['title' => 'Dibuja tus linderos', 'text' => 'Traza la finca sobre el mapa y calcula el área sola.'],
            ['title' => 'Capas inteligentes', 'text' => 'Catastro, suelos y relieve sobre tu propia finca.'],
            ['title' => 'Marca tus puntos', 'text' => 'Bebederos, corrales y potreros, incluso sin señal.'],
        ]],
        'animal-movements' => ['path' => 'movimientos', 'steps' => [
            ['title' => 'Registra una venta', 'text' => 'Animales, peso, comprador y valor en un solo formulario.'],
            ['title' => 'Traslados entre fincas', 'text' => 'El inventario de cada finca se actualiza solo.'],
            ['title' => 'Todo el historial', 'text' => 'Compras, ventas y traslados con fecha y responsable.'],
        ]],
        'reports' => ['path' => 'reportes', 'steps' => [
            ['title' => 'Elige el reporte', 'text' => 'Inventario, reproducción, producción y más.'],
            ['title' => 'Filtra lo que necesitas', 'text' => 'Por finca, fechas y categoría de animal.'],
            ['title' => 'Descárgalo', 'text' => 'En Excel o PDF, listo para el banco, el ICA o tu contador.'],
        ]],
        'cattle-prices' => ['path' => 'precios', 'steps' => [
            ['title' => 'Precios de referencia', 'text' => 'El valor por kilo de cada categoría de ganado.'],
            ['title' => 'Mira la tendencia', 'text' => 'Si el precio viene subiendo o bajando antes de vender.'],
            ['title' => 'Valor de tu hato', 'text' => 'Cuánto vale hoy tu ganado según su peso y categoría.'],
        ]],
        'assistant' => ['path' => 'asistente', 'steps' => [
            ['title' => 'Pregúntale a tu hato', 'text' => 'Escribe como le hablarías a tu mayordomo.'],
            ['title' => 'Respuesta al instante', 'text' => 'Con los datos reales de tus fincas.'],
            ['title' => 'Ve al detalle', 'text' => 'Abre la lista de animales con un toque.'],
        ]],
        'herd-insights' => ['path' => 'alertas', 'steps' => [
            ['title' => 'Alertas que llegan solas', 'text' => 'Vacas vacías, partos atrasados, lotes sin ganar peso y caídas de leche.'],
            ['title' => 'Te dice por qué', 'text' => 'El dato que disparó la alerta y una sugerencia para corregirlo.'],
            ['title' => 'Actúa a tiempo', 'text' => 'Abre el animal y agenda la tarea antes de perder plata.'],
        ]],
        'workday' => ['path' => 'jornada', 'steps' => [
            ['title' => 'Elige tarea y lote', 'text' => 'Vacunar, desparasitar o pesar todo un lote de una vez.'],
            ['title' => 'Lee la chapeta', 'text' => 'Apunta la cámara al número y el animal queda marcado.'],
            ['title' => 'Guarda el lote completo', 'text' => 'Ve cuántos faltan; el avance no se pierde sin señal.'],
        ]],
        'voice' => ['path' => 'voz', 'steps' => [
            ['title' => 'Dilo en voz alta', 'text' => 'Toca el micrófono y habla como siempre, sin formularios.'],
            ['title' => 'La app lo entiende', 'text' => 'Saca el animal, el evento, la fecha y los datos de tu frase.'],
            ['title' => 'Confirma y listo', 'text' => 'Revisas, corriges si hace falta y queda registrado.'],
        ]],
        'activity-log' => ['path' => 'bitacora', 'steps' => [
            ['title' => 'Todo queda registrado', 'text' => 'Cada cambio con la persona, la fecha y la hora.'],
            ['title' => 'Antes y después', 'text' => 'Mira exactamente qué valor cambió.'],
            ['title' => 'Filtra por persona', 'text' => 'Revisa lo que hizo cada trabajador.'],
        ]],
    ];

    /**
     * @return array{module: string, path: string, steps: list<array{title: string, text: string}>}|null
     */
    public static function for(string $module): ?array
    {
        $demo = self::DEMOS[$module] ?? null;

        return $demo && view()->exists("billing.demos.scenes.{$module}") ? ['module' => $module, ...$demo] : null;
    }
}
