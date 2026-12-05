<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rotación de potreros: desde cuándo está ocupado o en descanso, metas de días y labores de mantenimiento.
     */
    public function up(): void
    {
        Schema::table('paddocks', function (Blueprint $table) {
            $table->date('occupied_since')->nullable()->after('capacity');
            $table->date('vacated_at')->nullable()->after('occupied_since');
            $table->unsignedSmallInteger('rest_days_target')->nullable()->after('vacated_at');
            $table->unsignedSmallInteger('max_occupation_days')->nullable()->after('rest_days_target');
            $table->date('last_fertilized_at')->nullable()->after('max_occupation_days');
            $table->date('last_fumigated_at')->nullable()->after('last_fertilized_at');
        });

        // Punto de partida con el historial de traslados que ya existe.
        DB::table('paddocks')->orderBy('id')->select('id')->each(function (object $paddock): void {
            $isOccupied = DB::table('animals')
                ->where('paddock_id', $paddock->id)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->exists();

            $lastMovement = DB::table('animal_movements')
                ->where($isOccupied ? 'to_paddock_id' : 'from_paddock_id', $paddock->id)
                ->max('movement_date');

            if ($lastMovement !== null) {
                DB::table('paddocks')->where('id', $paddock->id)->update([
                    $isOccupied ? 'occupied_since' : 'vacated_at' => $lastMovement,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('paddocks', function (Blueprint $table) {
            $table->dropColumn(['occupied_since', 'vacated_at', 'rest_days_target', 'max_occupation_days', 'last_fertilized_at', 'last_fumigated_at']);
        });
    }
};
