<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agrega los módulos nuevos a los planes que ya existen: alertas inteligentes y modo jornada desde
 * Profesional; registro por voz solo en Hacienda. El plan Gratis no los trae. El superadministrador
 * puede cambiarlo después desde la administración de planes.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const MODULES_BY_PLAN = [
        'profesional' => ['herd-insights', 'workday'],
        'hacienda' => ['herd-insights', 'workday', 'voice'],
    ];

    public function up(): void
    {
        foreach (self::MODULES_BY_PLAN as $slug => $modules) {
            $planId = DB::table('plans')->where('slug', $slug)->value('id');

            if ($planId === null) {
                continue;
            }

            foreach ($modules as $module) {
                DB::table('plan_modules')->updateOrInsert(['plan_id' => $planId, 'module' => $module]);
            }
        }
    }

    public function down(): void
    {
        DB::table('plan_modules')->whereIn('module', ['herd-insights', 'workday', 'voice'])->delete();
    }
};
