<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El número de arete y el código de finca eran únicos en toda la plataforma: un cliente no podía usar un número
 * que ya tuviera otro cliente, y el error le revelaba que ese número existía en otra cuenta. Ahora la unicidad del
 * arete la valida la app dentro de cada cuenta, y el código de finca es único por cuenta.
 *
 * MySQL usa estos índices compuestos para las llaves foráneas de farm_id y tenant_id, por eso al revertir se deja
 * primero un índice propio para cada llave antes de quitar el compuesto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animals', function (Blueprint $table): void {
            $table->dropUnique(['ear_tag']);
            $table->index(['farm_id', 'ear_tag']);
        });

        Schema::table('farms', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->unique(['tenant_id', 'code']);
        });

        $this->dropIndexIfPresent('animals', 'animals_farm_id_index');
        $this->dropIndexIfPresent('farms', 'farms_tenant_id_index');
    }

    public function down(): void
    {
        Schema::table('farms', function (Blueprint $table): void {
            $table->index('tenant_id');
            $table->dropUnique(['tenant_id', 'code']);
            $table->unique('code');
        });

        Schema::table('animals', function (Blueprint $table): void {
            $table->index('farm_id');
            $table->dropIndex(['farm_id', 'ear_tag']);
            $table->unique('ear_tag');
        });
    }

    private function dropIndexIfPresent(string $table, string $index): void
    {
        if (Schema::hasIndex($table, $index)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($index));
        }
    }
};
