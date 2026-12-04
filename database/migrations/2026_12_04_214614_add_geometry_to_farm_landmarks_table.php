<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('farm_landmarks', function (Blueprint $table): void {
            $table->longText('geometry_geojson')->nullable()->after('longitude');
            $table->decimal('length_m', 12, 2)->nullable()->after('geometry_geojson');
            $table->decimal('area_m2', 14, 2)->nullable()->after('length_m');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('farm_landmarks', function (Blueprint $table): void {
            $table->dropColumn(['geometry_geojson', 'length_m', 'area_m2']);
        });
    }
};
