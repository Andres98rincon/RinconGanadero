<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El área de la finca se captura en metros cuadrados; con 4 decimales en hectáreas se conserva
 * cada metro cuadrado sin redondear a centenas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farms', function (Blueprint $table) {
            $table->decimal('area_hectares', 16, 4)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('farms', function (Blueprint $table) {
            $table->decimal('area_hectares', 12, 2)->nullable()->change();
        });
    }
};
